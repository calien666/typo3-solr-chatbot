import { test, expect } from '@playwright/test';

// The answer of the chat endpoint must reach the browser while the model writes, not after it finished: the mocked
// Ollama sends its answer slowly in pieces, and the first token has to arrive well before the done event. The status
// lines have to arrive before the model sends anything.

const mock = process.env.MOCK_BASE_URL || 'http://mock:8080';
const endpoint = 'http://web/_chatbot/ask';

async function stub(request: object, response: object): Promise<void> {
  const result = await fetch(`${mock}/__admin/mappings`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ request, response }),
  });
  expect(result.ok).toBeTruthy();
}

test.beforeEach(async () => {
  await fetch(`${mock}/__admin/reset`, { method: 'POST' });
  await stub({ method: 'GET', urlPath: '/solr/core_en/select' }, {
    status: 200,
    jsonBody: {
      response: {
        numFound: 1,
        docs: [{
          id: 'a',
          uid: 1,
          chunkAnchor_stringS: 'c1',
          title: 'Contracts',
          pageTitle_stringS: 'Contracts',
          url: 'http://web/contracts#c1',
          content: 'The notice period is three months.',
        }],
      },
    },
  });
  const lines = [
    { message: { role: 'assistant', content: 'Three ' }, done: false },
    { message: { role: 'assistant', content: 'months ' }, done: false },
    { message: { role: 'assistant', content: '[1].' }, done: false },
    { done: true },
  ].map((line) => JSON.stringify(line) + '\n').join('');
  await stub({ method: 'POST', urlPath: '/ollama/api/chat' }, {
    status: 200,
    body: lines,
    chunkedDribbleDelay: { numberOfChunks: 4, totalDuration: 4000 },
  });
});

test('tokens of the answer arrive before it is done', async () => {
  const started = Date.now();
  const response = await fetch(endpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ question: 'How long is the notice period?' }),
  });

  expect(response.status).toBe(200);
  expect(response.headers.get('content-type')).toContain('application/x-ndjson');
  const reader = response.body!.getReader();
  const decoder = new TextDecoder();
  const arrivals: { type: string, at: number }[] = [];
  let buffer = '';
  for (;;) {
    const { done, value } = await reader.read();
    if (done) {
      break;
    }
    buffer += decoder.decode(value, { stream: true });
    let end: number;
    while ((end = buffer.indexOf('\n')) >= 0) {
      arrivals.push({ type: JSON.parse(buffer.slice(0, end)).type, at: Date.now() - started });
      buffer = buffer.slice(end + 1);
    }
  }

  const types = arrivals.map((arrival) => arrival.type);
  expect(types.slice(0, 3)).toEqual(['status', 'status', 'token']);
  expect(types.at(-1)).toBe('done');
  expect(types).not.toContain('error');
  const firstToken = arrivals[2].at;
  const doneAt = arrivals.at(-1)!.at;
  expect(doneAt - firstToken, JSON.stringify(arrivals)).toBeGreaterThan(1500);
  expect(firstToken - arrivals[1].at, JSON.stringify(arrivals)).toBeGreaterThan(500);
});

test('questions above the maximum length are rejected', async () => {
  const response = await fetch(endpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ question: 'x'.repeat(501) }),
  });

  expect(response.status).toBe(400);
  expect(await response.json()).toEqual({ error: 'invalid_request' });
});

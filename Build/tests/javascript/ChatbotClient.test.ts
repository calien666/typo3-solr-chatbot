import { afterEach, beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { ChatbotClient, HistoryStorage } from '../../Sources/TypeScript/ChatbotClient.js';
import { ChatServer } from './ChatServer.js';

class MemoryStorage implements HistoryStorage {
  readonly items = new Map<string, string>();

  getItem(key: string): string | null {
    return this.items.get(key) ?? null;
  }

  setItem(key: string, value: string): void {
    this.items.set(key, value);
  }

  removeItem(key: string): void {
    this.items.delete(key);
  }
}

type Received = [string, unknown];

function record(client: ChatbotClient): Received[] {
  const received: Received[] = [];
  for (const type of ['status', 'token', 'sources', 'notice', 'done', 'error']) {
    client.addEventListener(type, (event) => received.push([type, (event as CustomEvent).detail]));
  }
  return received;
}

const sources = [
  { id: 'a', title: 'Contracts', url: 'https://example.org/contracts#c1' },
  { id: 'b', title: 'Prices', url: 'https://example.org/prices#c7' },
];

let server: ChatServer;
let endpoint: string;

beforeEach(async () => {
  server = new ChatServer();
  endpoint = await server.start();
});

afterEach(async () => {
  await server.stop();
});

test('the question is posted as JSON with an empty history', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'done' }])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });

  await client.ask('How long is the notice period?');

  assert.equal(server.requests.length, 1);
  assert.equal(server.requests[0].method, 'POST');
  assert.equal(server.requests[0].contentType, 'application/json');
  assert.deepEqual(server.requests[0].body, { question: 'How long is the notice period?', history: [] });
});

test('every object of the stream is emitted as an event, in order', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([
    { type: 'token', text: 'Three ' },
    { type: 'token', text: 'months ' },
    { type: 'token', text: '[1].' },
    { type: 'sources', sources },
    { type: 'done' },
  ])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [
    ['token', { text: 'Three ' }],
    ['token', { text: 'months ' }],
    ['token', { text: '[1].' }],
    ['sources', { sources }],
    ['done', { answer: 'Three months [1].', sources }],
  ]);
});

test('a status before the answer is emitted with its code and is not part of the answer', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([
    { type: 'status', code: 'searching' },
    { type: 'status', code: 'writing' },
    { type: 'token', text: 'Yes.' },
    { type: 'sources', sources: [] },
    { type: 'done' },
  ])));
  const storage = new MemoryStorage();
  const client = new ChatbotClient({ endpoint, storage });
  const received = record(client);

  await client.ask('Is it so?');

  assert.deepEqual(received, [
    ['status', { code: 'searching' }],
    ['status', { code: 'writing' }],
    ['token', { text: 'Yes.' }],
    ['sources', { sources: [] }],
    ['done', { answer: 'Yes.', sources: [] }],
  ]);
  assert.deepEqual(client.conversation, [
    { role: 'user', content: 'Is it so?', sources: [] },
    { role: 'assistant', content: 'Yes.', sources: [] },
  ]);
});

test('a line split across network chunks is emitted once, also inside a multi-byte character', async () => {
  const line = new TextEncoder().encode(JSON.stringify({ type: 'token', text: 'Kündigung' }) + '\n');
  const umlaut = line.indexOf(0xc3) + 1;
  server.replyWith(ChatServer.stream([line.slice(0, umlaut), line.slice(umlaut), ...ChatServer.lines([{ type: 'done' }])]));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('Kündigung?');

  assert.deepEqual(received, [
    ['token', { text: 'Kündigung' }],
    ['done', { answer: 'Kündigung', sources: [] }],
  ]);
});

test('objects of an unknown type are ignored', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([
    { type: 'token', text: 'Yes.' },
    { type: 'progress', text: 'Searching…' },
    { type: 'done' },
  ])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('Is it so?');

  assert.deepEqual(received.map(([type]) => type), ['token', 'done']);
});

test('the notice of an answer is emitted, carried by done and stored with the answer', async () => {
  const notice = 'The linked pages are binding.';
  server.replyWith(ChatServer.stream(ChatServer.lines([
    { type: 'token', text: 'Three months [1].' },
    { type: 'sources', sources },
    { type: 'notice', text: notice },
    { type: 'done' },
  ])));
  const storage = new MemoryStorage();
  const client = new ChatbotClient({ endpoint, storage });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received.slice(2), [
    ['notice', { text: notice }],
    ['done', { answer: 'Three months [1].', sources, notice }],
  ]);
  assert.deepEqual(new ChatbotClient({ endpoint, storage }).conversation[1], {
    role: 'assistant',
    content: 'Three months [1].',
    sources,
    notice,
  });
});

test('a follow-up question carries the first question and its answer as history', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'token', text: 'Three months.' }, { type: 'sources', sources }, { type: 'done' }])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });

  await client.ask('How long is the notice period?');
  await client.ask('And for old contracts?');

  assert.deepEqual(server.requests[1].body, {
    question: 'And for old contracts?',
    history: [
      { role: 'user', content: 'How long is the notice period?' },
      { role: 'assistant', content: 'Three months.' },
    ],
  });
});

test('only the configured number of recent turns is sent', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'token', text: 'Answer.' }, { type: 'done' }])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage(), maximumHistoryTurns: 1 });

  await client.ask('First?');
  await client.ask('Second?');
  await client.ask('Third?');

  assert.deepEqual(server.requests[2].body, {
    question: 'Third?',
    history: [
      { role: 'user', content: 'Second?' },
      { role: 'assistant', content: 'Answer.' },
    ],
  });
});

test('the conversation is kept in the storage, with the sources of every answer', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'token', text: 'Three months.' }, { type: 'sources', sources }, { type: 'done' }])));
  const storage = new MemoryStorage();
  await new ChatbotClient({ endpoint, storage }).ask('How long is the notice period?');

  const client = new ChatbotClient({ endpoint, storage });

  assert.deepEqual(client.conversation, [
    { role: 'user', content: 'How long is the notice period?', sources: [] },
    { role: 'assistant', content: 'Three months.', sources },
  ]);
  await client.ask('And for old contracts?');
  assert.equal((server.requests[1].body as { history: unknown[] }).history.length, 2);
});

test('clearing empties the history of the next request', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'token', text: 'Three months.' }, { type: 'done' }])));
  const storage = new MemoryStorage();
  const client = new ChatbotClient({ endpoint, storage });
  await client.ask('How long is the notice period?');

  client.clear();
  await client.ask('And for old contracts?');

  assert.deepEqual(client.conversation.length, 2);
  assert.deepEqual(server.requests[1].body, { question: 'And for old contracts?', history: [] });
});

test('a rate limited request emits rate_limited with the retry delay', async () => {
  server.replyWith(ChatServer.json(429, { error: 'rate_limited' }, { 'Retry-After': '30' }));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [['error', { code: 'rate_limited', status: 429, retryAfter: 30 }]]);
});

test('a busy endpoint emits busy with the retry delay', async () => {
  server.replyWith(ChatServer.json(503, { error: 'busy' }, { 'Retry-After': '10' }));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [['error', { code: 'busy', status: 503, retryAfter: 10 }]]);
});

test('a rejected request emits the error code of its body', async () => {
  server.replyWith(ChatServer.json(400, { error: 'invalid_request' }));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [['error', { code: 'invalid_request', status: 400 }]]);
});

test('a disabled chatbot emits not_found', async () => {
  server.replyWith(ChatServer.json(404, { error: 'not_found' }));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [['error', { code: 'not_found', status: 404 }]]);
});

test('an error object in the stream ends the answer without storing it', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([
    { type: 'token', text: 'Three ' },
    { type: 'error', code: 'chat_model_failed' },
    { type: 'done' },
  ])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [
    ['token', { text: 'Three ' }],
    ['error', { code: 'chat_model_failed', status: 200 }],
  ]);
  assert.deepEqual(client.conversation, []);
});

test('an unreachable endpoint emits network_error', async () => {
  await server.stop();
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received, [['error', { code: 'network_error' }]]);
  server = new ChatServer();
  await server.start();
});

test('a stream ending without done emits invalid_response', async () => {
  server.replyWith(ChatServer.stream(ChatServer.lines([{ type: 'token', text: 'Three ' }])));
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);

  await client.ask('How long is the notice period?');

  assert.deepEqual(received.map(([type]) => type), ['token', 'error']);
  assert.deepEqual(received[1][1], { code: 'invalid_response', status: 200 });
  assert.deepEqual(client.conversation, []);
});

test('cancelling aborts the request, emits no further token and stores nothing', async () => {
  server.replyWith(async (response) => {
    response.writeHead(200, { 'Content-Type': 'application/x-ndjson' });
    response.write(JSON.stringify({ type: 'token', text: 'Three ' }) + '\n');
    await new Promise((resolve) => setTimeout(resolve, 300));
    response.end(ChatServer.lines([{ type: 'token', text: 'months.' }, { type: 'done' }]).join(''));
  });
  const client = new ChatbotClient({ endpoint, storage: new MemoryStorage() });
  const received = record(client);
  client.addEventListener('token', () => client.cancel());

  await client.ask('How long is the notice period?');
  await new Promise((resolve) => setTimeout(resolve, 400));

  assert.deepEqual(received, [['token', { text: 'Three ' }]]);
  assert.deepEqual(client.conversation, []);
  assert.equal(client.busy, false);
});

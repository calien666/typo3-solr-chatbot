import { test, expect, Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

// The sites of Build/Scripts/setupAcceptanceComposer.sh: "main" loads the widget, "client" only the client module,
// "none" nothing. Solr and Ollama are answered by the WireMock server.

const mock = process.env.MOCK_BASE_URL || 'http://mock:8080';
const widgetPage = 'http://web/';
const clientPage = 'http://web/client/';
const nonePage = 'http://web/none/';
const germanPage = 'http://web/de/';
const informalPage = 'http://web/informal/';
const informalGermanPage = 'http://web/informal/de/';
const notice = 'The linked pages are binding. Please check dates, deadlines and fees there.';

async function stub(request: object, response: object): Promise<void> {
  const result = await fetch(`${mock}/__admin/mappings`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ request, response }),
  });
  expect(result.ok).toBeTruthy();
}

async function stubAnswer(tokens: string[], options: { delay?: number, wait?: number } = {}): Promise<void> {
  const lines = [
    ...tokens.map((token) => ({ message: { role: 'assistant', content: token }, done: false })),
    { done: true },
  ].map((line) => JSON.stringify(line) + '\n').join('');
  await stub({ method: 'POST', urlPath: '/ollama/api/chat' }, {
    status: 200,
    body: lines,
    ...(options.delay ? { chunkedDribbleDelay: { numberOfChunks: tokens.length + 1, totalDuration: options.delay } } : {}),
    ...(options.wait ? { fixedDelayMilliseconds: options.wait } : {}),
  });
}

/** An answer of many lines, taller than the message list */
function longAnswer(): string[] {
  return Array.from({ length: 60 }, (_, line) => `Line ${line + 1} of a long answer about notice periods [1].\n`);
}

/** Where a message is in the visible area of the message list, in CSS pixels from the top of the list */
async function positionInList(page: Page, text: string): Promise<{ top: number, bottom: number, height: number, padding: number }> {
  return page.locator('solr-chatbot').evaluate((element, wanted) => {
    const list = element.shadowRoot!.querySelector('.messages')!;
    const messages = Array.from(list.querySelectorAll('.message')).filter((message) => message.textContent === wanted);
    const message = messages[messages.length - 1];
    const listBox = list.getBoundingClientRect();
    const box = message.getBoundingClientRect();
    return { top: box.top - listBox.top, bottom: box.bottom - listBox.top, height: listBox.height, padding: parseFloat(getComputedStyle(list).paddingTop) };
  }, text);
}

async function scriptUrls(page: Page): Promise<string[]> {
  return page.evaluate(() => Array.from(document.querySelectorAll('script[src]')).map((script) => (script as HTMLScriptElement).src));
}

async function open(page: Page): Promise<void> {
  await page.goto(widgetPage);
  await page.locator('solr-chatbot').getByRole('button', { name: 'Ask a question' }).click();
}

async function ask(page: Page, question: string): Promise<void> {
  await page.locator('solr-chatbot').getByRole('textbox', { name: 'Your question' }).fill(question);
  await page.keyboard.press('Enter');
}

test.beforeEach(async () => {
  await fetch(`${mock}/__admin/reset`, { method: 'POST' });
  await stub({ method: 'GET', urlPath: '/solr/core_en/select' }, {
    status: 200,
    jsonBody: {
      response: {
        numFound: 2,
        docs: [
          {
            id: 'a',
            uid: 1,
            chunkAnchor_stringS: 'c1',
            title: 'Notice period',
            pageTitle_stringS: 'Contracts',
            url: 'http://web/contracts#c1',
            content: 'The notice period is three months.',
          },
          {
            id: 'b',
            uid: 1,
            chunkAnchor_stringS: 'c2',
            title: 'Old contracts',
            pageTitle_stringS: 'Contracts',
            url: 'http://web/contracts#c2',
            content: 'Contracts before 2020 keep six months.',
          },
        ],
      },
    },
  });
});

test.describe('loading modes', () => {
  test('the widget page has a chatbot element and no script but those of the extension', async ({ page }) => {
    const scripts: string[] = [];
    page.on('request', (request) => {
      if (request.resourceType() === 'script') {
        scripts.push(new URL(request.url()).pathname);
      }
    });
    await page.goto(widgetPage);

    await expect(page.locator('solr-chatbot')).toHaveCount(1);
    await expect(page.locator('solr-chatbot').getByRole('button', { name: 'Ask a question' })).toBeVisible();
    expect(scripts.length).toBeGreaterThan(0);
    for (const script of scripts) {
      expect(script).toMatch(/\/JavaScript\/(SolrChatbotElement|ChatbotClient|WidgetLabels|WidgetStyles)\.js$/);
    }
  });

  test('client only: the client is loaded and answers, no chatbot element is rendered', async ({ page }) => {
    await stubAnswer(['Three ', 'months.']);
    await page.goto(clientPage);

    await expect(page.locator('solr-chatbot')).toHaveCount(0);
    const client = (await scriptUrls(page)).find((url) => url.includes('/JavaScript/ChatbotClient.js'));
    expect(client).toBeDefined();
    const answer = await page.evaluate(async (url) => {
      const { ChatbotClient } = await import(url);
      const chatbot = new ChatbotClient({ endpoint: '/client/_chatbot/ask' });
      return new Promise((resolve) => {
        chatbot.addEventListener('done', (event: CustomEvent) => resolve(event.detail.answer));
        chatbot.addEventListener('error', (event: CustomEvent) => resolve('error: ' + event.detail.code));
        chatbot.ask('How long is the notice period?');
      });
    }, client!);
    expect(answer).toBe('Three months.');
  });

  test('none: the page loads no JavaScript of the extension', async ({ page }) => {
    await page.goto(nonePage);

    await expect(page.locator('solr-chatbot')).toHaveCount(0);
    expect((await scriptUrls(page)).filter((url) => url.includes('/JavaScript/'))).toEqual([]);
  });
});

test.describe('widget', () => {
  test('keyboard only: open, type, send, and focus stays in the input', async ({ page }) => {
    await stubAnswer(['Three ', 'months ', '[1].']);
    await page.goto(widgetPage);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('button', { name: 'Ask a question' }).focus();
    await page.keyboard.press('Enter');
    const input = widget.getByRole('textbox', { name: 'Your question' });
    await expect(input).toBeFocused();
    await page.keyboard.type('How long is the notice period?');
    await page.keyboard.press('Enter');

    await expect(widget.locator('ol').getByText('Three months [1].')).toBeVisible();
    await expect(input).toBeFocused();
    await expect(input).toHaveValue('');
  });

  test('closing with Escape returns focus to the launcher', async ({ page }) => {
    await open(page);
    const widget = page.locator('solr-chatbot');
    await expect(widget.getByRole('textbox', { name: 'Your question' })).toBeFocused();

    await page.keyboard.press('Escape');

    await expect(widget.getByRole('dialog')).toBeHidden();
    await expect(widget.getByRole('button', { name: 'Ask a question' })).toBeFocused();
  });

  test('closing with the close button returns focus to the launcher', async ({ page }) => {
    await open(page);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('button', { name: 'Close' }).click();

    await expect(widget.getByRole('dialog')).toBeHidden();
    await expect(widget.getByRole('button', { name: 'Ask a question' })).toBeFocused();
  });

  test('markup in an answer is shown as text', async ({ page }) => {
    let alerted = false;
    page.on('dialog', async (dialog) => {
      alerted = true;
      await dialog.dismiss();
    });
    await stubAnswer(['<img src=x onerror=alert(1)>']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('textbox', { name: 'Your question' }).fill('Show me markup');
    await page.keyboard.press('Enter');

    await expect(widget.locator('ol').getByText('<img src=x onerror=alert(1)>')).toBeVisible();
    await expect(widget.locator('img')).toHaveCount(0);
    expect(alerted).toBe(false);
  });

  test('the sources of an answer are links to their anchored URLs', async ({ page }) => {
    await stubAnswer(['Three months [1], before 2020 six [2].']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('textbox', { name: 'Your question' }).fill('How long is the notice period?');
    await page.keyboard.press('Enter');

    await expect(widget.getByRole('link', { name: 'Contracts - Notice period' })).toHaveAttribute('href', 'http://web/contracts#c1');
    await expect(widget.getByRole('link', { name: 'Contracts - Old contracts' })).toHaveAttribute('href', 'http://web/contracts#c2');
  });

  test('the sources are numbered with the numbers the answer cites', async ({ page }) => {
    await stubAnswer(['Before 2020 six months [2].']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'And for old contracts?');

    const items = widget.locator('.source-list > li');
    await expect(items).toHaveCount(1);
    await expect(items.first().getByRole('link', { name: 'Contracts - Old contracts' })).toHaveAttribute('href', 'http://web/contracts#c2');
    expect(await items.first().evaluate((item) => [item.parentElement!.tagName, (item as HTMLLIElement).value])).toEqual(['OL', 2]);
  });

  test('a source link is a block, so its number stays on its first line when the title wraps', async ({ page }) => {
    await stubAnswer(['Three months [1].']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    const link = widget.locator('.source-list > li > a').first();
    await expect(link).toBeVisible();
    expect(await link.evaluate((element) => getComputedStyle(element).display)).toBe('block');
  });

  test('the launcher is hidden while the panel is open and gets focus back on close', async ({ page }) => {
    await open(page);
    const widget = page.locator('solr-chatbot');
    const launcher = widget.getByRole('button', { name: 'Ask a question', includeHidden: true });

    await expect(launcher).toBeHidden();
    await expect(widget.getByRole('textbox', { name: 'Your question' })).toBeFocused();
    await page.keyboard.press('Escape');

    await expect(launcher).toBeVisible();
    await expect(launcher).toBeFocused();
  });

  test('the live region announces the complete answer once, not every token', async ({ page }) => {
    await stubAnswer(['Three ', 'months ', 'notice [1].'], { delay: 1500 });
    await open(page);
    const widget = page.locator('solr-chatbot');
    await page.evaluate(() => {
      const region = document.querySelector('solr-chatbot')!.shadowRoot!.querySelector('[aria-live]')!;
      const announced: string[] = [];
      (window as unknown as { announced: string[] }).announced = announced;
      new MutationObserver(() => announced.push(region.textContent ?? '')).observe(region, { childList: true, characterData: true, subtree: true });
    });

    await widget.getByRole('textbox', { name: 'Your question' }).fill('How long is the notice period?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Three months notice [1].')).toBeVisible();

    const announced = await page.evaluate(() => (window as unknown as { announced: string[] }).announced.filter((text) => text !== ''));
    expect(announced).toEqual(['Searching the website …', 'Writing the answer …', `Three months notice [1]. ${notice}`]);
  });

  test('until the first token the answer shows what the endpoint is doing', async ({ page }) => {
    await stub({ method: 'GET', urlPath: '/solr/core_en/select' }, {
      status: 200,
      fixedDelayMilliseconds: 1500,
      jsonBody: {
        response: {
          numFound: 1,
          docs: [{ id: 'a', uid: 1, chunkAnchor_stringS: 'c1', title: 'Notice period', pageTitle_stringS: 'Contracts', url: 'http://web/contracts#c1', content: 'Three months.' }],
        },
      },
    });
    await stubAnswer(['Three months [1].'], { wait: 1500 });
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    const status = widget.locator('.answer .status');
    const spinner = status.locator('.spinner');
    await expect(status).toHaveText('Searching the website …');
    await expect(spinner).toBeVisible();
    await expect(spinner).toHaveAttribute('aria-hidden', 'true');
    expect(await spinner.evaluate((element) => getComputedStyle(element).animationName)).toBe('solr-chatbot-spin');
    await expect(status).toHaveText('Writing the answer …');
    await expect(widget.locator('ol').getByText('Three months [1].')).toBeVisible();
    await expect(status).toHaveCount(0);
    await expect(widget.locator('.spinner')).toHaveCount(0);
  });

  test('the spinner goes away when the answer is stopped or fails', async ({ page }) => {
    await stubAnswer(['Three months [1].'], { wait: 3000 });
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');
    await expect(widget.locator('.spinner')).toBeVisible();
    await widget.getByRole('button', { name: 'Stop' }).click();
    await expect(widget.locator('.spinner')).toHaveCount(0);

    await stub({ method: 'POST', urlPath: '/ollama/api/chat' }, { status: 500, body: 'down', fixedDelayMilliseconds: 1000 });
    await ask(page, 'How long is the notice period?');
    await expect(widget.locator('.spinner')).toBeVisible();
    await expect(widget.locator('ol').getByText('The question could not be answered. Please try again later.')).toBeVisible();
    await expect(widget.locator('.spinner')).toHaveCount(0);
  });

  test('a site can resize, recolour or hide the spinner', async ({ page }) => {
    await stubAnswer(['Three months [1].'], { wait: 3000 });
    await open(page);
    const widget = page.locator('solr-chatbot');
    await widget.evaluate((element) => {
      (element as HTMLElement).style.setProperty('--solr-chatbot-spinner-size', '20px');
      (element as HTMLElement).style.setProperty('--solr-chatbot-spinner-color', 'rgb(255, 0, 0)');
    });

    await ask(page, 'How long is the notice period?');

    const spinner = widget.locator('.spinner');
    await expect(spinner).toHaveCSS('width', '20px');
    await expect(spinner).toHaveCSS('border-top-color', 'rgb(255, 0, 0)');
    await page.addStyleTag({ content: 'solr-chatbot::part(spinner) { display: none; }' });
    await expect(spinner).toBeHidden();
    await expect(widget.locator('.answer .status')).toHaveText('Writing the answer …');
  });

  test('with reduced motion the status is not animated', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await stubAnswer(['Three months [1].'], { wait: 1500 });
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    const status = widget.locator('.answer .status');
    await expect(status).toHaveText('Writing the answer …');
    await expect(status.locator('.spinner')).toBeVisible();
    expect(await status.locator('.spinner').evaluate((element) => getComputedStyle(element).animationName)).toBe('none');
  });

  test('the question of a long answer stays visible when the answer is complete, and the page does not scroll', async ({ page }) => {
    await stubAnswer(longAnswer(), { delay: 1000 });
    await open(page);
    const widget = page.locator('solr-chatbot');
    const scrollBefore = await page.evaluate(() => window.scrollY);

    await ask(page, 'How long is the notice period?');
    await expect(widget.getByRole('link', { name: 'Contracts - Notice period' })).toBeAttached();

    const question = await positionInList(page, 'How long is the notice period?');
    expect(question.top).toBeGreaterThanOrEqual(0);
    expect(question.bottom).toBeLessThanOrEqual(question.height);
    expect(await page.evaluate(() => window.scrollY)).toBe(scrollBefore);
  });

  test('a visitor who scrolls the list while an answer is written is not pulled back', async ({ page }) => {
    await stubAnswer(longAnswer(), { delay: 4000 });
    await open(page);
    const widget = page.locator('solr-chatbot');
    await ask(page, 'How long is the notice period?');
    await expect(widget.locator('.answer p').getByText('Line 10 of a long answer', { exact: false })).toBeAttached();

    const scrolled = await widget.evaluate((element) => {
      const list = element.shadowRoot!.querySelector('.messages')!;
      list.scrollTop = list.scrollHeight;
      return list.scrollTop;
    });
    await expect(widget.locator('.answer[aria-busy]')).toHaveCount(0);

    const after = await widget.evaluate((element) => element.shadowRoot!.querySelector('.messages')!.scrollTop);
    expect(after).toBeGreaterThanOrEqual(scrolled - 1);
  });

  test('a question sent while an answer is pending leaves no pending answer behind', async ({ page }) => {
    await stubAnswer(['Three months [1].'], { wait: 2000 });
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');
    await expect(widget.locator('.spinner')).toBeVisible();
    await ask(page, 'And for old contracts?');

    await expect(widget.locator('.answer[aria-busy]')).toHaveCount(0);
    await expect(widget.locator('.spinner')).toHaveCount(0);
    await expect(widget.locator('.messages > .message.answer')).toHaveCount(1);
  });

  test('a new question moves to the top of the message list', async ({ page }) => {
    await stubAnswer(longAnswer());
    await open(page);
    const widget = page.locator('solr-chatbot');
    await ask(page, 'How long is the notice period?');
    await expect(widget.getByRole('link', { name: 'Contracts - Notice period' })).toBeAttached();

    await ask(page, 'And for old contracts?');
    await expect(widget.locator('.answer[aria-busy]')).toHaveCount(0);
    await expect(widget.locator('.messages > .message')).toHaveCount(4);

    const question = await positionInList(page, 'And for old contracts?');
    expect(Math.abs(question.top - question.padding)).toBeLessThanOrEqual(2);
  });

  test('after an error the question stays in the input', async ({ page }) => {
    await stub({ method: 'POST', urlPath: '/ollama/api/chat' }, { status: 500, body: 'down' });
    await open(page);
    const widget = page.locator('solr-chatbot');
    const input = widget.getByRole('textbox', { name: 'Your question' });

    await input.fill('How long is the notice period?');
    await page.keyboard.press('Enter');

    await expect(widget.locator('ol').getByText('The question could not be answered. Please try again later.')).toBeVisible();
    await expect(input).toHaveValue('How long is the notice period?');
  });

  test('the conversation is shown again after a reload and can be cleared', async ({ page }) => {
    await stubAnswer(['Three months.']);
    await open(page);
    const widget = page.locator('solr-chatbot');
    await widget.getByRole('textbox', { name: 'Your question' }).fill('How long is the notice period?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Three months.')).toBeVisible();

    await page.reload();
    await widget.getByRole('button', { name: 'Ask a question' }).click();
    await expect(widget.locator('ol').getByText('How long is the notice period?')).toBeVisible();
    await expect(widget.locator('ol').getByText('Three months.')).toBeVisible();

    await widget.getByRole('button', { name: 'New conversation' }).click();
    await expect(widget.locator('ol').getByText('Three months.')).toHaveCount(0);
  });

  test('after a reload the message list shows the last question at its top', async ({ page }) => {
    await stubAnswer(longAnswer());
    await open(page);
    const widget = page.locator('solr-chatbot');
    for (const question of ['How long is the notice period?', 'And for old contracts?']) {
      await ask(page, question);
      await expect(widget.locator('.answer[aria-busy]')).toHaveCount(0);
      await expect(widget.locator('.answer .sources')).toHaveCount(question === 'And for old contracts?' ? 2 : 1);
    }

    await page.reload();
    await widget.getByRole('button', { name: 'Ask a question' }).click();
    await expect(widget.locator('.messages > .message')).toHaveCount(4);

    const question = await positionInList(page, 'And for old contracts?');
    expect(Math.abs(question.top - question.padding)).toBeLessThanOrEqual(2);
  });

  test('every control is at least 24 by 24 CSS pixels', async ({ page }) => {
    await stubAnswer(['Three months [1].']);
    await open(page);
    const widget = page.locator('solr-chatbot');
    await widget.getByRole('textbox', { name: 'Your question' }).fill('How long is the notice period?');
    await page.keyboard.press('Enter');
    await expect(widget.getByRole('link', { name: 'Contracts - Notice period' })).toBeVisible();

    for (const control of await widget.locator('button:visible, a:visible').all()) {
      const box = await control.boundingBox();
      expect(box!.width, await control.textContent() ?? '').toBeGreaterThanOrEqual(24);
      expect(box!.height, await control.textContent() ?? '').toBeGreaterThanOrEqual(24);
    }
  });

  test('a site colour set on the element is used for the accent', async ({ page }) => {
    await page.goto(widgetPage);
    await page.locator('solr-chatbot').evaluate((element) => (element as HTMLElement).style.setProperty('--solr-chatbot-accent', 'rgb(255, 0, 0)'));

    await page.locator('solr-chatbot').getByRole('button', { name: 'Ask a question' }).click();

    await expect(page.locator('solr-chatbot').getByRole('button', { name: 'Send' })).toHaveCSS('background-color', 'rgb(255, 0, 0)');
  });
});

test.describe('notice and busy endpoint', () => {
  test('the notice of an answer is shown below its sources, also after a reload', async ({ page }) => {
    await stubAnswer(['Three months [1].']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    const shown = widget.locator('ol').getByText(notice);
    await expect(shown).toBeVisible();
    const below = await widget.locator('.messages').evaluate((list, text) => {
      const sources = list.querySelector('.sources');
      const element = Array.from(list.querySelectorAll('*')).find((candidate) => candidate.textContent === text);
      return sources !== null && element !== undefined && (sources.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;
    }, notice);
    expect(below).toBe(true);

    await page.reload();
    await widget.getByRole('button', { name: 'Ask a question' }).click();
    await expect(widget.locator('ol').getByText(notice)).toBeVisible();
  });

  test('a busy endpoint gets its own message and the question stays in the input', async ({ page }) => {
    await page.route('**/_chatbot/ask', (route) => route.fulfill({ status: 503, headers: { 'Retry-After': '10' }, json: { error: 'busy' } }));
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    await expect(widget.locator('ol').getByText('Many questions at the moment, please try again shortly.')).toBeVisible();
    await expect(widget.getByRole('textbox', { name: 'Your question' })).toHaveValue('How long is the notice period?');
  });
});

test.describe('accessibility', () => {
  test('axe finds no WCAG 2.2 A or AA violation in the widget with an answer, sources and notice', async ({ page }) => {
    await stubAnswer(['Three months [1], before 2020 six [2].']);
    await open(page);
    await ask(page, 'How long is the notice period?');
    await expect(page.locator('solr-chatbot').locator('ol').getByText(notice)).toBeVisible();

    const results = await new AxeBuilder({ page })
      .include('solr-chatbot')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
      .analyze();

    expect(results.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`)).toEqual([]);
  });

  test('at 400 % zoom the widget reflows without horizontal scrolling and keeps working', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 256 });
    await stubAnswer(['Three months [1].']);
    await open(page);
    const widget = page.locator('solr-chatbot');

    await ask(page, 'How long is the notice period?');

    await expect(widget.locator('ol').getByText('Three months [1].')).toBeVisible();
    await widget.getByRole('link', { name: 'Contracts - Notice period' }).scrollIntoViewIfNeeded();
    await expect(widget.getByRole('link', { name: 'Contracts - Notice period' })).toBeInViewport();
    for (const name of ['Send', 'Close', 'New conversation']) {
      await widget.getByRole('button', { name }).scrollIntoViewIfNeeded();
      await expect(widget.getByRole('button', { name })).toBeInViewport();
    }
    const overflow = await page.evaluate(() => {
      const panel = document.querySelector('solr-chatbot')!.shadowRoot!.querySelector('[role="dialog"]')!;
      return {
        page: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        panel: panel.scrollWidth - panel.clientWidth,
        right: panel.getBoundingClientRect().right - document.documentElement.clientWidth,
      };
    });
    expect(overflow.page).toBeLessThanOrEqual(0);
    expect(overflow.panel).toBeLessThanOrEqual(0);
    expect(overflow.right).toBeLessThanOrEqual(0);
  });

  test('moving focus to the page behind the open widget closes it, so the focused element is not hidden', async ({ page }) => {
    await open(page);
    const widget = page.locator('solr-chatbot');
    const pageLink = page.getByRole('link', { name: 'Page link' });

    for (let i = 0; i < 8 && !(await pageLink.evaluate((link) => link === document.activeElement)); i++) {
      await page.keyboard.press('Shift+Tab');
    }

    await expect(pageLink).toBeFocused();
    await expect(widget.getByRole('dialog')).toBeHidden();
    await expect(widget.getByRole('button', { name: 'Ask a question' })).toBeVisible();
  });

  test('the panel cannot be moved or resized by dragging, so nothing needs a dragging movement', async ({ page }) => {
    await open(page);

    const dragging = await page.locator('solr-chatbot').evaluate((element) => {
      const root = element.shadowRoot!;
      return {
        draggable: root.querySelectorAll('[draggable="true"]').length,
        resize: getComputedStyle(root.querySelector('[role="dialog"]')!).resize,
      };
    });

    expect(dragging).toEqual({ draggable: 0, resize: 'none' });
  });

  test('with reduced motion the widget opens and closes without animation', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page);

    const motion = await page.locator('solr-chatbot').evaluate((element) => {
      const durations: string[] = [];
      for (const node of [element, ...Array.from(element.shadowRoot!.querySelectorAll('*'))]) {
        const style = getComputedStyle(node);
        durations.push(style.transitionDuration, style.animationDuration);
      }
      return durations.filter((duration) => duration.split(',').some((part) => parseFloat(part) > 0));
    });

    expect(motion).toEqual([]);
  });

  test('on an English page every label is English and the widget has the language of the page', async ({ page }) => {
    await page.goto(widgetPage);
    const widget = page.locator('solr-chatbot');
    await expect(widget.getByRole('button', { name: 'Ask a question' })).toHaveCount(1);
    await widget.getByRole('button', { name: 'Ask a question' }).click();

    const language = await widget.evaluate((element) => [element.closest('[lang]')?.getAttribute('lang') ?? '', document.documentElement.lang]);
    expect(language[0]).toBe(language[1]);
    expect(language[0]).toMatch(/^en/);
    for (const name of ['Close', 'New conversation', 'Send']) {
      await expect(widget.getByRole('button', { name })).toHaveCount(1);
    }
    await expect(widget.getByRole('textbox', { name: 'Your question' })).toBeVisible();
    await expect(widget.getByRole('dialog', { name: 'Questions about this website' })).toBeVisible();
  });

  test('on a German page every label is German, the notice and the busy message included', async ({ page }) => {
    await stub({ method: 'GET', urlPath: '/solr/core_de/select' }, {
      status: 200,
      jsonBody: {
        response: {
          numFound: 1,
          docs: [
            {
              id: 'a',
              uid: 1,
              chunkAnchor_stringS: 'c1',
              title: 'Kündigungsfrist',
              pageTitle_stringS: 'Verträge',
              url: 'http://web/de/vertraege#c1',
              content: 'Die Kündigungsfrist beträgt drei Monate.',
            },
          ],
        },
      },
    });
    await stubAnswer(['Drei Monate [1].']);
    await page.goto(germanPage);
    const widget = page.locator('solr-chatbot');

    const language = await widget.evaluate((element) => [element.closest('[lang]')?.getAttribute('lang') ?? '', document.documentElement.lang]);
    expect(language[0]).toBe(language[1]);
    expect(language[0]).toMatch(/^de/);
    await expect(widget).toHaveAttribute('label-searching', 'Suche auf der Website …');
    await expect(widget).toHaveAttribute('label-writing', 'Formuliere Antwort …');
    await widget.getByRole('button', { name: 'Frage stellen' }).click();
    await widget.getByRole('textbox', { name: 'Ihre Frage' }).fill('Wie lang ist die Kündigungsfrist?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Verbindlich sind die verlinkten Seiten. Bitte prüfen Sie Termine, Fristen und Gebühren dort.')).toBeVisible();

    await page.route('**/_chatbot/ask', (route) => route.fulfill({ status: 503, headers: { 'Retry-After': '10' }, json: { error: 'busy' } }));
    await widget.getByRole('textbox', { name: 'Ihre Frage' }).fill('Und für alte Verträge?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Gerade gibt es viele Fragen. Bitte versuchen Sie es gleich noch einmal.')).toBeVisible();
  });
});

test.describe('informal address form', () => {
  test('on a German page the labels, the notice and the busy message say "du"', async ({ page }) => {
    await stub({ method: 'GET', urlPath: '/solr/core_de/select' }, {
      status: 200,
      jsonBody: {
        response: {
          numFound: 1,
          docs: [
            {
              id: 'a',
              uid: 1,
              chunkAnchor_stringS: 'c1',
              title: 'Kündigungsfrist',
              pageTitle_stringS: 'Verträge',
              url: 'http://web/de/vertraege#c1',
              content: 'Die Kündigungsfrist beträgt drei Monate.',
            },
          ],
        },
      },
    });
    await stubAnswer(['Drei Monate [1].']);
    await page.goto(informalGermanPage);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('button', { name: 'Frage stellen' }).click();
    await widget.getByRole('textbox', { name: 'Deine Frage' }).fill('Wie lang ist die Kündigungsfrist?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Verbindlich sind die verlinkten Seiten. Bitte prüfe Termine, Fristen und Gebühren dort.')).toBeVisible();

    await page.route('**/_chatbot/ask', (route) => route.fulfill({ status: 503, headers: { 'Retry-After': '10' }, json: { error: 'busy' } }));
    await widget.getByRole('textbox', { name: 'Deine Frage' }).fill('Und für alte Verträge?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Gerade gibt es viele Fragen. Bitte versuche es gleich noch einmal.')).toBeVisible();
  });

  test('on an English page every label is the same as with the formal address form', async ({ page }) => {
    await stubAnswer(['Three months [1].']);
    await page.goto(informalPage);
    const widget = page.locator('solr-chatbot');

    await widget.getByRole('button', { name: 'Ask a question' }).click();
    await widget.getByRole('textbox', { name: 'Your question' }).fill('How long is the notice period?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText(notice)).toBeVisible();

    await page.route('**/_chatbot/ask', (route) => route.fulfill({ status: 503, headers: { 'Retry-After': '10' }, json: { error: 'busy' } }));
    await widget.getByRole('textbox', { name: 'Your question' }).fill('And for old contracts?');
    await page.keyboard.press('Enter');
    await expect(widget.locator('ol').getByText('Many questions at the moment, please try again shortly.')).toBeVisible();
  });
});

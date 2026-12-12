import { ChatbotClient, ChatSource, DoneDetail, ErrorDetail, StatusDetail, TokenDetail } from './ChatbotClient.js';
import { WidgetLabels } from './WidgetLabels.js';
import { widgetStyles } from './WidgetStyles.js';

/**
 * The default chat widget: `<solr-chatbot endpoint="/_chatbot/ask"></solr-chatbot>`.
 *
 * Attributes: `endpoint` (required), `history-turns`, `maximum-length` and the `label-*` texts of WidgetLabels.
 * The launcher is hidden while the panel is open. Until the first token of an answer arrives, the answer shows what the
 * endpoint is doing. The message list scrolls so that the latest question stays visible.
 * Sites restyle it with the `--solr-chatbot-*` custom properties and the parts `launcher`, `panel`, `header`,
 * `title`, `clear`, `close`, `messages`, `message`, `question`, `answer`, `status`, `spinner`, `status-text`,
 * `sources`, `source`, `notice`, `form`, `input`, `send` and `stop`.
 */
export class SolrChatbotElement extends HTMLElement {
  private client: ChatbotClient | null = null;
  private labels: WidgetLabels | null = null;
  private answer: HTMLElement | null = null;
  private latestQuestion: HTMLElement | null = null;
  /** Scroll position the list was last moved to; a different position means the visitor scrolled themselves */
  private followedTo: number | null = null;
  private question = '';
  private readonly root: ShadowRoot;

  constructor() {
    super();
    this.root = this.attachShadow({ mode: 'open' });
  }

  connectedCallback(): void {
    if (this.client !== null) {
      return;
    }
    this.labels = new WidgetLabels(this);
    this.client = new ChatbotClient({
      endpoint: this.getAttribute('endpoint') ?? '_chatbot/ask',
      maximumHistoryTurns: this.numberAttribute('history-turns', 6),
    });
    this.render();
    this.listen(this.client);
    for (const entry of this.client.conversation) {
      this.addMessage(entry.role === 'user' ? 'question' : 'answer', entry.content, entry.sources, entry.notice);
    }
  }

  disconnectedCallback(): void {
    this.client?.cancel();
  }

  private get panel(): HTMLElement {
    return this.byPart('panel');
  }

  private get launcher(): HTMLButtonElement {
    return this.byPart('launcher') as HTMLButtonElement;
  }

  private get messages(): HTMLElement {
    return this.byPart('messages');
  }

  private get input(): HTMLTextAreaElement {
    return this.byPart('input') as HTMLTextAreaElement;
  }

  private render(): void {
    const labels = this.labels!;
    const style = document.createElement('style');
    style.textContent = widgetStyles;
    const panel = this.element('section', 'panel', { role: 'dialog', 'aria-labelledby': 'title', id: 'panel', hidden: '' });
    const header = this.element('div', 'header');
    header.append(
      this.element('h2', 'title', { id: 'title' }, labels.get('title')),
      this.element('button', 'clear', { type: 'button' }, labels.get('clear')),
      this.element('button', 'close', { type: 'button' }, labels.get('close')),
    );
    const form = this.element('form', 'form');
    const maximumLength = this.numberAttribute('maximum-length', 0);
    form.append(
      this.element('label', 'label', { for: 'input' }, labels.get('input')),
      this.element('textarea', 'input', { id: 'input', rows: '2', ...(maximumLength > 0 ? { maxlength: String(maximumLength) } : {}) }),
      this.element('button', 'send', { type: 'submit', class: 'primary' }, labels.get('send')),
      this.element('button', 'stop', { type: 'button', hidden: '' }, labels.get('stop')),
    );
    panel.append(header, this.element('ol', 'messages'), form);
    const live = this.element('div', 'live', { 'aria-live': 'polite', class: 'visually-hidden' });
    const launcher = this.element('button', 'launcher', { type: 'button', 'aria-expanded': 'false', 'aria-controls': 'panel', class: 'primary' }, labels.get('open'));
    this.root.append(style, panel, launcher, live);

    launcher.addEventListener('click', () => this.toggle());
    this.byPart('close').addEventListener('click', () => this.close(true));
    this.byPart('clear').addEventListener('click', () => this.clear());
    this.byPart('stop').addEventListener('click', () => this.stop());
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      this.send();
    });
    this.input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        this.send();
      }
    });
    panel.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        this.close(true);
      }
    });
    this.addEventListener('focusout', (event) => {
      const target = event.relatedTarget as Node | null;
      if (target !== null && !this.contains(target) && target !== this) {
        this.close(false);
      }
    });
  }

  private listen(client: ChatbotClient): void {
    client.addEventListener('status', (event) => this.showStatus((event as CustomEvent<StatusDetail>).detail.code));
    client.addEventListener('token', (event) => {
      const text = this.answer?.querySelector('p');
      if (text) {
        this.answer!.querySelector('.status')?.remove();
        text.textContent += (event as CustomEvent<TokenDetail>).detail.text;
        this.follow();
      }
    });
    client.addEventListener('done', (event) => {
      const detail = (event as CustomEvent<DoneDetail>).detail;
      this.complete(detail);
      this.announce(detail.notice === undefined ? detail.answer : `${detail.answer} ${detail.notice}`);
    });
    client.addEventListener('error', (event) => {
      const detail = (event as CustomEvent<ErrorDetail>).detail;
      const message = this.labels!.error(detail.code, detail.retryAfter);
      this.finish();
      this.addMessage('error', message, []);
      this.follow();
      this.restoreQuestion();
      this.announce(message);
    });
  }

  /** Shows a status code of the endpoint in the pending answer; codes without a label are ignored */
  private showStatus(code: string): void {
    const label = this.labels!.status(code);
    if (this.answer === null || label === null || this.answer.querySelector('p')?.textContent !== '') {
      return;
    }
    let status = this.answer.querySelector('.status-text');
    if (status === null) {
      const box = this.element('span', 'status');
      box.append(this.element('span', 'spinner', { 'aria-hidden': 'true' }), this.element('span', 'status-text'));
      this.answer.prepend(box);
      status = box.querySelector('.status-text')!;
    }
    if (status.textContent !== label) {
      status.textContent = label;
      this.announce(label);
    }
    this.follow();
  }

  private toggle(): void {
    if (this.panel.hidden) {
      this.panel.hidden = false;
      this.launcher.setAttribute('aria-expanded', 'true');
      this.launcher.hidden = true;
      this.follow(true);
      this.input.focus();
      return;
    }
    this.close(true);
  }

  private close(returnFocus: boolean): void {
    if (this.panel.hidden) {
      return;
    }
    this.panel.hidden = true;
    this.launcher.setAttribute('aria-expanded', 'false');
    this.launcher.hidden = false;
    if (returnFocus) {
      this.launcher.focus();
    }
  }

  private send(): void {
    const question = this.input.value.trim();
    if (question === '' || this.client === null) {
      return;
    }
    this.finish();
    this.question = question;
    this.input.value = '';
    this.addMessage('question', question, []);
    this.answer = this.addMessage('answer', '', []);
    this.answer.setAttribute('aria-busy', 'true');
    this.byPart('stop').hidden = false;
    this.follow(true);
    void this.client.ask(question);
  }

  private stop(): void {
    this.client?.cancel();
    this.finish();
    this.restoreQuestion();
    this.announce(this.labels!.get('stopped'));
    this.input.focus();
  }

  private clear(): void {
    this.client?.clear();
    this.finish();
    this.messages.replaceChildren();
    this.latestQuestion = null;
    this.followedTo = null;
    this.input.focus();
  }

  /** Completes the answer being written in place, so the scroll position stays */
  private complete(detail: DoneDetail): void {
    const answer = this.answer;
    this.answer = null;
    this.byPart('stop').hidden = true;
    if (answer === null) {
      return;
    }
    answer.querySelector('.status')?.remove();
    answer.querySelector('p')!.textContent = detail.answer;
    this.appendDetails(answer, detail.sources, detail.notice ?? '');
    answer.removeAttribute('aria-busy');
    this.follow();
  }

  /** Removes the answer being written */
  private finish(): void {
    this.answer?.remove();
    this.answer = null;
    this.byPart('stop').hidden = true;
  }

  /**
   * Scrolls the message list, never the page, towards its end, but not beyond the top of the latest question, so the
   * question stays visible while a long answer grows below it. Once the visitor scrolls the list themselves, it is
   * left where they put it until the next question; `restart` starts following again.
   */
  private follow(restart = false): void {
    const list = this.messages;
    if (this.latestQuestion === null || this.panel.hidden) {
      return;
    }
    if (!restart && this.followedTo !== null && Math.abs(list.scrollTop - this.followedTo) > 1) {
      this.followedTo = null;
    }
    if (!restart && this.followedTo === null) {
      return;
    }
    const padding = Number.parseFloat(getComputedStyle(list).paddingTop) || 0;
    const questionTop = list.scrollTop + this.latestQuestion.getBoundingClientRect().top - list.getBoundingClientRect().top - padding;
    list.scrollTop = Math.min(list.scrollHeight - list.clientHeight, Math.max(0, questionTop));
    this.followedTo = list.scrollTop;
  }

  private restoreQuestion(): void {
    if (this.input.value === '') {
      this.input.value = this.question;
    }
  }

  private addMessage(kind: 'question' | 'answer' | 'error', text: string, sources: ChatSource[], notice = ''): HTMLElement {
    const message = this.element('li', kind === 'error' ? 'message answer' : `message ${kind}`, { class: `message ${kind}` });
    message.append(this.element('p', 'text', {}, text));
    this.appendDetails(message, sources, notice);
    this.messages.append(message);
    if (kind === 'question') {
      this.latestQuestion = message;
    }
    return message;
  }

  private appendDetails(message: HTMLElement, sources: ChatSource[], notice: string): void {
    const links = sources.map((source) => this.sourceItem(source));
    if (links.length > 0) {
      const list = this.element('ol', 'source-list');
      list.append(...links);
      const box = this.element('div', 'sources');
      box.append(this.element('p', 'sources-title', {}, this.labels!.get('sources')), list);
      message.append(box);
    }
    if (notice !== '') {
      message.append(this.element('p', 'notice', {}, notice));
    }
  }

  /** Numbered with the source id, so the item "2." is the source the answer cites as [2] */
  private sourceItem(source: ChatSource): HTMLElement {
    const item = document.createElement('li');
    const number = Number.parseInt(source.id, 10);
    if (number > 0) {
      item.value = number;
    }
    const url = SolrChatbotElement.safeUrl(source.url);
    item.append(url === null ? document.createTextNode(source.title) : this.element('a', 'source', { href: url }, source.title));
    return item;
  }

  private announce(text: string): void {
    this.byPart('live').textContent = text;
  }

  private element(tag: string, part: string, attributes: Record<string, string> = {}, text = ''): HTMLElement {
    const element = document.createElement(tag);
    element.setAttribute('part', part);
    if (!('class' in attributes)) {
      element.className = part.split(' ')[0];
    }
    for (const [name, value] of Object.entries(attributes)) {
      element.setAttribute(name, value);
    }
    element.dataset.part = part.split(' ')[0];
    if (text !== '') {
      element.textContent = text;
    }
    return element;
  }

  private byPart(name: string): HTMLElement {
    return this.root.querySelector(`[data-part="${name}"]`) as HTMLElement;
  }

  private numberAttribute(name: string, fallback: number): number {
    const value = Number.parseInt(this.getAttribute(name) ?? '', 10);
    return Number.isNaN(value) ? fallback : value;
  }

  /** Only web links are rendered as links, so a source can never run script */
  private static safeUrl(url: string): string | null {
    try {
      const parsed = new URL(url, document.baseURI);
      return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.href : null;
    } catch {
      return null;
    }
  }
}

if (!customElements.get('solr-chatbot')) {
  customElements.define('solr-chatbot', SolrChatbotElement);
}

/**
 * Client for the chat endpoint of EXT:solr_chatbot, without dependencies, for any user interface.
 *
 *   import { ChatbotClient } from '…/Resources/Public/JavaScript/ChatbotClient.js';
 *   const client = new ChatbotClient({ endpoint: '/_chatbot/ask' });
 *   client.addEventListener('token', (event) => output.append(event.detail.text));
 *   await client.ask('How long is the notice period?');
 *
 * Before the first token, `status` events tell what the endpoint is doing (`searching`, then `writing`); show them until
 * the first token arrives, and ignore codes you do not know. Every request ends with exactly one `done` or one `error`
 * event, or with none when it was cancelled. An answer based on sources may bring a `notice` (the linked pages are
 * binding); show it with the answer. Render the texts as text, never as HTML.
 */

export interface ChatSource {
  id: string;
  title: string;
  url: string;
}

export interface ChatEntry {
  role: 'user' | 'assistant';
  content: string;
  sources: ChatSource[];
  /** The notice sent with an answer, if any */
  notice?: string;
}

/** `code` is `searching` while the site's content is searched and `writing` while the chat model is asked */
export interface StatusDetail {
  code: string;
}

export interface TokenDetail {
  text: string;
}

export interface SourcesDetail {
  sources: ChatSource[];
}

export interface NoticeDetail {
  text: string;
}

export interface DoneDetail {
  answer: string;
  sources: ChatSource[];
  notice?: string;
}

/**
 * `code` is the error code of the endpoint (`rate_limited`, `busy`, `invalid_request`, `chat_model_failed`, …) or one of the
 * client: `network_error` when the endpoint could not be reached, `invalid_response` when the answer was broken.
 */
export interface ErrorDetail {
  code: string;
  status?: number;
  retryAfter?: number;
}

export type HistoryStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

export interface ChatbotClientOptions {
  /** URL of the chat endpoint, `<language base>_chatbot/ask` */
  endpoint: string;
  /** Number of recent question and answer pairs sent with a question; the endpoint rejects more than it allows */
  maximumHistoryTurns?: number;
  /** Where the conversation is kept; `sessionStorage` when omitted, nowhere when null */
  storage?: HistoryStorage | null;
  storageKey?: string;
}

/**
 * Splits text received in pieces into the objects of its JSON lines.
 */
export class NdjsonParser {
  private buffer = '';

  /**
   * @throws SyntaxError when a complete line is no JSON
   */
  push(text: string): unknown[] {
    const lines = (this.buffer + text).split('\n');
    this.buffer = lines.pop() ?? '';
    return this.parse(lines);
  }

  end(): unknown[] {
    const rest = this.buffer;
    this.buffer = '';
    return this.parse([rest]);
  }

  private parse(lines: string[]): unknown[] {
    const objects: unknown[] = [];
    for (const line of lines) {
      const trimmed = line.trim();
      if (trimmed !== '') {
        objects.push(JSON.parse(trimmed));
      }
    }
    return objects;
  }
}

class Conversation {
  private entries: ChatEntry[];

  constructor(private readonly storage: HistoryStorage | null, private readonly key: string) {
    this.entries = this.load();
  }

  get all(): ChatEntry[] {
    return this.entries.map((entry) => ({ ...entry, sources: [...entry.sources] }));
  }

  recent(turns: number): { role: string, content: string }[] {
    return turns < 1 ? [] : this.entries.slice(-2 * turns).map(({ role, content }) => ({ role, content }));
  }

  add(question: string, answer: Answer): void {
    const entry: ChatEntry = { role: 'assistant', content: answer.text, sources: answer.sources };
    if (answer.notice !== '') {
      entry.notice = answer.notice;
    }
    this.entries.push({ role: 'user', content: question, sources: [] }, entry);
    this.storage?.setItem(this.key, JSON.stringify(this.entries));
  }

  clear(): void {
    this.entries = [];
    this.storage?.removeItem(this.key);
  }

  private load(): ChatEntry[] {
    try {
      const stored: unknown = JSON.parse(this.storage?.getItem(this.key) ?? '[]');
      return Array.isArray(stored) ? stored.filter((entry): entry is ChatEntry => this.isEntry(entry)) : [];
    } catch {
      return [];
    }
  }

  private isEntry(entry: unknown): boolean {
    const candidate = entry as Partial<ChatEntry> | null;
    return typeof candidate?.content === 'string' && (candidate.role === 'user' || candidate.role === 'assistant')
      && Array.isArray(candidate.sources);
  }
}

class Answer {
  text = '';
  sources: ChatSource[] = [];
  notice = '';
  finished = false;

  get detail(): DoneDetail {
    return this.notice === '' ? { answer: this.text, sources: this.sources } : { answer: this.text, sources: this.sources, notice: this.notice };
  }
}

class ResponseError {
  constructor(readonly detail: ErrorDetail) {
  }
}

export class ChatbotClient extends EventTarget {
  private readonly endpoint: string;
  private readonly maximumHistoryTurns: number;
  private readonly history: Conversation;
  private controller: AbortController | null = null;

  constructor(options: ChatbotClientOptions) {
    super();
    this.endpoint = options.endpoint;
    this.maximumHistoryTurns = options.maximumHistoryTurns ?? 6;
    const storage = options.storage === undefined ? ChatbotClient.sessionStorage() : options.storage;
    this.history = new Conversation(storage, options.storageKey ?? `solr-chatbot:${options.endpoint}`);
  }

  /** The questions and answers so far, oldest first */
  get conversation(): ChatEntry[] {
    return this.history.all;
  }

  get busy(): boolean {
    return this.controller !== null;
  }

  /**
   * Sends a question with the recent history and emits the events of its answer. A running question is cancelled
   * first. Resolves when the answer is complete, failed or cancelled.
   */
  async ask(question: string): Promise<void> {
    this.cancel();
    const controller = new AbortController();
    this.controller = controller;
    try {
      const answer = await this.request(question, controller.signal);
      this.history.add(question, answer);
      this.emit('done', answer.detail);
    } catch (error) {
      if (!controller.signal.aborted) {
        this.emit('error', error instanceof ResponseError ? error.detail : { code: 'network_error' });
      }
    } finally {
      if (this.controller === controller) {
        this.controller = null;
      }
    }
  }

  /** Aborts the running question; its partial answer is not kept */
  cancel(): void {
    this.controller?.abort();
    this.controller = null;
  }

  /** Forgets the conversation */
  clear(): void {
    this.cancel();
    this.history.clear();
  }

  private async request(question: string, signal: AbortSignal): Promise<Answer> {
    const response = await fetch(this.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/x-ndjson' },
      body: JSON.stringify({ question, history: this.history.recent(this.maximumHistoryTurns) }),
      credentials: 'same-origin',
      signal,
    });
    if (!response.ok || response.body === null) {
      throw new ResponseError(await ChatbotClient.rejection(response));
    }
    return this.read(response.body.getReader(), response.status, signal);
  }

  private async read(reader: ReadableStreamDefaultReader<Uint8Array>, status: number, signal: AbortSignal): Promise<Answer> {
    const decoder = new TextDecoder();
    const parser = new NdjsonParser();
    const answer = new Answer();
    try {
      for (;;) {
        const { done, value } = await reader.read();
        const objects = done ? parser.push(decoder.decode()).concat(parser.end()) : parser.push(decoder.decode(value, { stream: true }));
        for (const object of objects) {
          this.handle(object, answer, status, signal);
        }
        if (done || answer.finished) {
          break;
        }
      }
    } catch (error) {
      throw error instanceof SyntaxError ? new ResponseError({ code: 'invalid_response', status }) : error;
    } finally {
      void reader.cancel().catch(() => undefined);
    }
    if (!answer.finished) {
      throw new ResponseError({ code: 'invalid_response', status });
    }
    return answer;
  }

  private handle(object: unknown, answer: Answer, status: number, signal: AbortSignal): void {
    const event = (object ?? {}) as Record<string, unknown>;
    if (signal.aborted || answer.finished) {
      return;
    }
    switch (event.type) {
      case 'status':
        this.emit('status', { code: String(event.code ?? '') });
        break;
      case 'token':
        answer.text += String(event.text ?? '');
        this.emit('token', { text: String(event.text ?? '') });
        break;
      case 'sources':
        answer.sources = ChatbotClient.sources(event.sources);
        this.emit('sources', { sources: answer.sources });
        break;
      case 'notice':
        answer.notice = String(event.text ?? '');
        this.emit('notice', { text: answer.notice });
        break;
      case 'error':
        throw new ResponseError({ code: String(event.code ?? 'invalid_response'), status });
      case 'done':
        answer.finished = true;
        break;
    }
  }

  private emit(type: string, detail: object): void {
    this.dispatchEvent(new CustomEvent(type, { detail }));
  }

  private static async rejection(response: Response): Promise<ErrorDetail> {
    let code = `http_${response.status}`;
    try {
      const body: unknown = await response.json();
      const error = (body as { error?: unknown } | null)?.error;
      code = typeof error === 'string' && error !== '' ? error : code;
    } catch {
      // The body is no JSON; the status code stands for the error.
    }
    const retryAfter = Number.parseInt(response.headers.get('Retry-After') ?? '', 10);
    return Number.isNaN(retryAfter) ? { code, status: response.status } : { code, status: response.status, retryAfter };
  }

  private static sources(value: unknown): ChatSource[] {
    if (!Array.isArray(value)) {
      return [];
    }
    return value.map((source) => ({
      id: String(source?.id ?? ''),
      title: String(source?.title ?? ''),
      url: String(source?.url ?? ''),
    }));
  }

  private static sessionStorage(): HistoryStorage | null {
    try {
      return typeof sessionStorage === 'undefined' ? null : sessionStorage;
    } catch {
      return null;
    }
  }
}

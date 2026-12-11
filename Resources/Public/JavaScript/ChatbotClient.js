/*
 * This file is part of the package calien/solr-chatbot.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */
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
var __awaiter = (this && this.__awaiter) || function (thisArg, _arguments, P, generator) {
    function adopt(value) { return value instanceof P ? value : new P(function (resolve) { resolve(value); }); }
    return new (P || (P = Promise))(function (resolve, reject) {
        function fulfilled(value) { try { step(generator.next(value)); } catch (e) { reject(e); } }
        function rejected(value) { try { step(generator["throw"](value)); } catch (e) { reject(e); } }
        function step(result) { result.done ? resolve(result.value) : adopt(result.value).then(fulfilled, rejected); }
        step((generator = generator.apply(thisArg, _arguments || [])).next());
    });
};
/**
 * Splits text received in pieces into the objects of its JSON lines.
 */
export class NdjsonParser {
    constructor() {
        this.buffer = '';
    }
    /**
     * @throws SyntaxError when a complete line is no JSON
     */
    push(text) {
        var _a;
        const lines = (this.buffer + text).split('\n');
        this.buffer = (_a = lines.pop()) !== null && _a !== void 0 ? _a : '';
        return this.parse(lines);
    }
    end() {
        const rest = this.buffer;
        this.buffer = '';
        return this.parse([rest]);
    }
    parse(lines) {
        const objects = [];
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
    constructor(storage, key) {
        this.storage = storage;
        this.key = key;
        this.entries = this.load();
    }
    get all() {
        return this.entries.map((entry) => (Object.assign(Object.assign({}, entry), { sources: [...entry.sources] })));
    }
    recent(turns) {
        return turns < 1 ? [] : this.entries.slice(-2 * turns).map(({ role, content }) => ({ role, content }));
    }
    add(question, answer) {
        var _a;
        const entry = { role: 'assistant', content: answer.text, sources: answer.sources };
        if (answer.notice !== '') {
            entry.notice = answer.notice;
        }
        this.entries.push({ role: 'user', content: question, sources: [] }, entry);
        (_a = this.storage) === null || _a === void 0 ? void 0 : _a.setItem(this.key, JSON.stringify(this.entries));
    }
    clear() {
        var _a;
        this.entries = [];
        (_a = this.storage) === null || _a === void 0 ? void 0 : _a.removeItem(this.key);
    }
    load() {
        var _a, _b;
        try {
            const stored = JSON.parse((_b = (_a = this.storage) === null || _a === void 0 ? void 0 : _a.getItem(this.key)) !== null && _b !== void 0 ? _b : '[]');
            return Array.isArray(stored) ? stored.filter((entry) => this.isEntry(entry)) : [];
        }
        catch (_c) {
            return [];
        }
    }
    isEntry(entry) {
        const candidate = entry;
        return typeof (candidate === null || candidate === void 0 ? void 0 : candidate.content) === 'string' && (candidate.role === 'user' || candidate.role === 'assistant')
            && Array.isArray(candidate.sources);
    }
}
class Answer {
    constructor() {
        this.text = '';
        this.sources = [];
        this.notice = '';
        this.finished = false;
    }
    get detail() {
        return this.notice === '' ? { answer: this.text, sources: this.sources } : { answer: this.text, sources: this.sources, notice: this.notice };
    }
}
class ResponseError {
    constructor(detail) {
        this.detail = detail;
    }
}
export class ChatbotClient extends EventTarget {
    constructor(options) {
        var _a, _b;
        super();
        this.controller = null;
        this.endpoint = options.endpoint;
        this.maximumHistoryTurns = (_a = options.maximumHistoryTurns) !== null && _a !== void 0 ? _a : 6;
        const storage = options.storage === undefined ? ChatbotClient.sessionStorage() : options.storage;
        this.history = new Conversation(storage, (_b = options.storageKey) !== null && _b !== void 0 ? _b : `solr-chatbot:${options.endpoint}`);
    }
    /** The questions and answers so far, oldest first */
    get conversation() {
        return this.history.all;
    }
    get busy() {
        return this.controller !== null;
    }
    /**
     * Sends a question with the recent history and emits the events of its answer. A running question is cancelled
     * first. Resolves when the answer is complete, failed or cancelled.
     */
    ask(question) {
        return __awaiter(this, void 0, void 0, function* () {
            this.cancel();
            const controller = new AbortController();
            this.controller = controller;
            try {
                const answer = yield this.request(question, controller.signal);
                this.history.add(question, answer);
                this.emit('done', answer.detail);
            }
            catch (error) {
                if (!controller.signal.aborted) {
                    this.emit('error', error instanceof ResponseError ? error.detail : { code: 'network_error' });
                }
            }
            finally {
                if (this.controller === controller) {
                    this.controller = null;
                }
            }
        });
    }
    /** Aborts the running question; its partial answer is not kept */
    cancel() {
        var _a;
        (_a = this.controller) === null || _a === void 0 ? void 0 : _a.abort();
        this.controller = null;
    }
    /** Forgets the conversation */
    clear() {
        this.cancel();
        this.history.clear();
    }
    request(question, signal) {
        return __awaiter(this, void 0, void 0, function* () {
            const response = yield fetch(this.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/x-ndjson' },
                body: JSON.stringify({ question, history: this.history.recent(this.maximumHistoryTurns) }),
                credentials: 'same-origin',
                signal,
            });
            if (!response.ok || response.body === null) {
                throw new ResponseError(yield ChatbotClient.rejection(response));
            }
            return this.read(response.body.getReader(), response.status, signal);
        });
    }
    read(reader, status, signal) {
        return __awaiter(this, void 0, void 0, function* () {
            const decoder = new TextDecoder();
            const parser = new NdjsonParser();
            const answer = new Answer();
            try {
                for (;;) {
                    const { done, value } = yield reader.read();
                    const objects = done ? parser.push(decoder.decode()).concat(parser.end()) : parser.push(decoder.decode(value, { stream: true }));
                    for (const object of objects) {
                        this.handle(object, answer, status, signal);
                    }
                    if (done || answer.finished) {
                        break;
                    }
                }
            }
            catch (error) {
                throw error instanceof SyntaxError ? new ResponseError({ code: 'invalid_response', status }) : error;
            }
            finally {
                void reader.cancel().catch(() => undefined);
            }
            if (!answer.finished) {
                throw new ResponseError({ code: 'invalid_response', status });
            }
            return answer;
        });
    }
    handle(object, answer, status, signal) {
        var _a, _b, _c, _d, _e;
        const event = (object !== null && object !== void 0 ? object : {});
        if (signal.aborted || answer.finished) {
            return;
        }
        switch (event.type) {
            case 'status':
                this.emit('status', { code: String((_a = event.code) !== null && _a !== void 0 ? _a : '') });
                break;
            case 'token':
                answer.text += String((_b = event.text) !== null && _b !== void 0 ? _b : '');
                this.emit('token', { text: String((_c = event.text) !== null && _c !== void 0 ? _c : '') });
                break;
            case 'sources':
                answer.sources = ChatbotClient.sources(event.sources);
                this.emit('sources', { sources: answer.sources });
                break;
            case 'notice':
                answer.notice = String((_d = event.text) !== null && _d !== void 0 ? _d : '');
                this.emit('notice', { text: answer.notice });
                break;
            case 'error':
                throw new ResponseError({ code: String((_e = event.code) !== null && _e !== void 0 ? _e : 'invalid_response'), status });
            case 'done':
                answer.finished = true;
                break;
        }
    }
    emit(type, detail) {
        this.dispatchEvent(new CustomEvent(type, { detail }));
    }
    static rejection(response) {
        return __awaiter(this, void 0, void 0, function* () {
            var _a;
            let code = `http_${response.status}`;
            try {
                const body = yield response.json();
                const error = body === null || body === void 0 ? void 0 : body.error;
                code = typeof error === 'string' && error !== '' ? error : code;
            }
            catch (_b) {
                // The body is no JSON; the status code stands for the error.
            }
            const retryAfter = Number.parseInt((_a = response.headers.get('Retry-After')) !== null && _a !== void 0 ? _a : '', 10);
            return Number.isNaN(retryAfter) ? { code, status: response.status } : { code, status: response.status, retryAfter };
        });
    }
    static sources(value) {
        if (!Array.isArray(value)) {
            return [];
        }
        return value.map((source) => {
            var _a, _b, _c;
            return ({
                id: String((_a = source === null || source === void 0 ? void 0 : source.id) !== null && _a !== void 0 ? _a : ''),
                title: String((_b = source === null || source === void 0 ? void 0 : source.title) !== null && _b !== void 0 ? _b : ''),
                url: String((_c = source === null || source === void 0 ? void 0 : source.url) !== null && _c !== void 0 ? _c : ''),
            });
        });
    }
    static sessionStorage() {
        try {
            return typeof sessionStorage === 'undefined' ? null : sessionStorage;
        }
        catch (_a) {
            return null;
        }
    }
}

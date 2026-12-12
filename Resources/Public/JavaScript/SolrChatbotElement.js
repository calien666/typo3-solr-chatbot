/*
 * This file is part of the package calien/solr-chatbot.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */
import { ChatbotClient } from './ChatbotClient.js';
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
    constructor() {
        super();
        this.client = null;
        this.labels = null;
        this.answer = null;
        this.latestQuestion = null;
        /** Scroll position the list was last moved to; a different position means the visitor scrolled themselves */
        this.followedTo = null;
        this.question = '';
        this.root = this.attachShadow({ mode: 'open' });
    }
    connectedCallback() {
        var _a;
        if (this.client !== null) {
            return;
        }
        this.labels = new WidgetLabels(this);
        this.client = new ChatbotClient({
            endpoint: (_a = this.getAttribute('endpoint')) !== null && _a !== void 0 ? _a : '_chatbot/ask',
            maximumHistoryTurns: this.numberAttribute('history-turns', 6),
        });
        this.render();
        this.listen(this.client);
        for (const entry of this.client.conversation) {
            this.addMessage(entry.role === 'user' ? 'question' : 'answer', entry.content, entry.sources, entry.notice);
        }
    }
    disconnectedCallback() {
        var _a;
        (_a = this.client) === null || _a === void 0 ? void 0 : _a.cancel();
    }
    get panel() {
        return this.byPart('panel');
    }
    get launcher() {
        return this.byPart('launcher');
    }
    get messages() {
        return this.byPart('messages');
    }
    get input() {
        return this.byPart('input');
    }
    render() {
        const labels = this.labels;
        const style = document.createElement('style');
        style.textContent = widgetStyles;
        const panel = this.element('section', 'panel', { role: 'dialog', 'aria-labelledby': 'title', id: 'panel', hidden: '' });
        const header = this.element('div', 'header');
        header.append(this.element('h2', 'title', { id: 'title' }, labels.get('title')), this.element('button', 'clear', { type: 'button' }, labels.get('clear')), this.element('button', 'close', { type: 'button' }, labels.get('close')));
        const form = this.element('form', 'form');
        const maximumLength = this.numberAttribute('maximum-length', 0);
        form.append(this.element('label', 'label', { for: 'input' }, labels.get('input')), this.element('textarea', 'input', Object.assign({ id: 'input', rows: '2' }, (maximumLength > 0 ? { maxlength: String(maximumLength) } : {}))), this.element('button', 'send', { type: 'submit', class: 'primary' }, labels.get('send')), this.element('button', 'stop', { type: 'button', hidden: '' }, labels.get('stop')));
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
            const target = event.relatedTarget;
            if (target !== null && !this.contains(target) && target !== this) {
                this.close(false);
            }
        });
    }
    listen(client) {
        client.addEventListener('status', (event) => this.showStatus(event.detail.code));
        client.addEventListener('token', (event) => {
            var _a, _b;
            const text = (_a = this.answer) === null || _a === void 0 ? void 0 : _a.querySelector('p');
            if (text) {
                (_b = this.answer.querySelector('.status')) === null || _b === void 0 ? void 0 : _b.remove();
                text.textContent += event.detail.text;
                this.follow();
            }
        });
        client.addEventListener('done', (event) => {
            const detail = event.detail;
            this.complete(detail);
            this.announce(detail.notice === undefined ? detail.answer : `${detail.answer} ${detail.notice}`);
        });
        client.addEventListener('error', (event) => {
            const detail = event.detail;
            const message = this.labels.error(detail.code, detail.retryAfter);
            this.finish();
            this.addMessage('error', message, []);
            this.follow();
            this.restoreQuestion();
            this.announce(message);
        });
    }
    /** Shows a status code of the endpoint in the pending answer; codes without a label are ignored */
    showStatus(code) {
        var _a;
        const label = this.labels.status(code);
        if (this.answer === null || label === null || ((_a = this.answer.querySelector('p')) === null || _a === void 0 ? void 0 : _a.textContent) !== '') {
            return;
        }
        let status = this.answer.querySelector('.status-text');
        if (status === null) {
            const box = this.element('span', 'status');
            box.append(this.element('span', 'spinner', { 'aria-hidden': 'true' }), this.element('span', 'status-text'));
            this.answer.prepend(box);
            status = box.querySelector('.status-text');
        }
        if (status.textContent !== label) {
            status.textContent = label;
            this.announce(label);
        }
        this.follow();
    }
    toggle() {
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
    close(returnFocus) {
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
    send() {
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
    stop() {
        var _a;
        (_a = this.client) === null || _a === void 0 ? void 0 : _a.cancel();
        this.finish();
        this.restoreQuestion();
        this.announce(this.labels.get('stopped'));
        this.input.focus();
    }
    clear() {
        var _a;
        (_a = this.client) === null || _a === void 0 ? void 0 : _a.clear();
        this.finish();
        this.messages.replaceChildren();
        this.latestQuestion = null;
        this.followedTo = null;
        this.input.focus();
    }
    /** Completes the answer being written in place, so the scroll position stays */
    complete(detail) {
        var _a, _b;
        const answer = this.answer;
        this.answer = null;
        this.byPart('stop').hidden = true;
        if (answer === null) {
            return;
        }
        (_a = answer.querySelector('.status')) === null || _a === void 0 ? void 0 : _a.remove();
        answer.querySelector('p').textContent = detail.answer;
        this.appendDetails(answer, detail.sources, (_b = detail.notice) !== null && _b !== void 0 ? _b : '');
        answer.removeAttribute('aria-busy');
        this.follow();
    }
    /** Removes the answer being written */
    finish() {
        var _a;
        (_a = this.answer) === null || _a === void 0 ? void 0 : _a.remove();
        this.answer = null;
        this.byPart('stop').hidden = true;
    }
    /**
     * Scrolls the message list, never the page, towards its end, but not beyond the top of the latest question, so the
     * question stays visible while a long answer grows below it. Once the visitor scrolls the list themselves, it is
     * left where they put it until the next question; `restart` starts following again.
     */
    follow(restart = false) {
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
    restoreQuestion() {
        if (this.input.value === '') {
            this.input.value = this.question;
        }
    }
    addMessage(kind, text, sources, notice = '') {
        const message = this.element('li', kind === 'error' ? 'message answer' : `message ${kind}`, { class: `message ${kind}` });
        message.append(this.element('p', 'text', {}, text));
        this.appendDetails(message, sources, notice);
        this.messages.append(message);
        if (kind === 'question') {
            this.latestQuestion = message;
        }
        return message;
    }
    appendDetails(message, sources, notice) {
        const links = sources.map((source) => this.sourceItem(source));
        if (links.length > 0) {
            const list = this.element('ol', 'source-list');
            list.append(...links);
            const box = this.element('div', 'sources');
            box.append(this.element('p', 'sources-title', {}, this.labels.get('sources')), list);
            message.append(box);
        }
        if (notice !== '') {
            message.append(this.element('p', 'notice', {}, notice));
        }
    }
    /** Numbered with the source id, so the item "2." is the source the answer cites as [2] */
    sourceItem(source) {
        const item = document.createElement('li');
        const number = Number.parseInt(source.id, 10);
        if (number > 0) {
            item.value = number;
        }
        const url = SolrChatbotElement.safeUrl(source.url);
        item.append(url === null ? document.createTextNode(source.title) : this.element('a', 'source', { href: url }, source.title));
        return item;
    }
    announce(text) {
        this.byPart('live').textContent = text;
    }
    element(tag, part, attributes = {}, text = '') {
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
    byPart(name) {
        return this.root.querySelector(`[data-part="${name}"]`);
    }
    numberAttribute(name, fallback) {
        var _a;
        const value = Number.parseInt((_a = this.getAttribute(name)) !== null && _a !== void 0 ? _a : '', 10);
        return Number.isNaN(value) ? fallback : value;
    }
    /** Only web links are rendered as links, so a source can never run script */
    static safeUrl(url) {
        try {
            const parsed = new URL(url, document.baseURI);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.href : null;
        }
        catch (_a) {
            return null;
        }
    }
}
if (!customElements.get('solr-chatbot')) {
    customElements.define('solr-chatbot', SolrChatbotElement);
}

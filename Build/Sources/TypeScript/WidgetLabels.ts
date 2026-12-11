/**
 * The texts of the `<solr-chatbot>` widget, read from its `label-*` attributes, English when an attribute is missing.
 * The TypoScript of the site set fills them in the language of the page.
 */
export class WidgetLabels {
  static readonly defaults = {
    title: 'Questions about this website',
    open: 'Ask a question',
    close: 'Close',
    input: 'Your question',
    send: 'Send',
    stop: 'Stop',
    clear: 'New conversation',
    sources: 'Sources',
    searching: 'Searching the website …',
    writing: 'Writing the answer …',
    stopped: 'The answer was stopped.',
    error: 'The question could not be answered. Please try again later.',
    rateLimited: 'Too many questions. Please try again in %s seconds.',
    busy: 'Many questions at the moment, please try again shortly.',
  };

  private readonly texts: Record<keyof typeof WidgetLabels.defaults, string>;

  constructor(element: HTMLElement) {
    this.texts = { ...WidgetLabels.defaults };
    for (const key of Object.keys(this.texts) as (keyof typeof WidgetLabels.defaults)[]) {
      const value = element.getAttribute('label-' + key.replace(/[A-Z]/g, (letter) => '-' + letter.toLowerCase()));
      if (value !== null && value.trim() !== '') {
        this.texts[key] = value;
      }
    }
  }

  get(key: keyof typeof WidgetLabels.defaults): string {
    return this.texts[key];
  }

  /** The label of a status code of the endpoint, null for a code without a label */
  status(code: string): string | null {
    if (code === 'searching') {
      return this.texts.searching;
    }
    return code === 'writing' ? this.texts.writing : null;
  }

  /** The error message for an error code of the client */
  error(code: string, retryAfter?: number): string {
    if (code === 'rate_limited' && retryAfter !== undefined) {
      return this.texts.rateLimited.replace('%s', String(retryAfter));
    }
    return code === 'busy' ? this.texts.busy : this.texts.error;
  }
}

/*
 * This file is part of the package calien/solr-chatbot.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */
/**
 * The styles of the `<solr-chatbot>` shadow root. Sites change them through the `--solr-chatbot-*` custom properties
 * on the element and through its parts (`solr-chatbot::part(panel)`); the colours they set must keep enough contrast.
 */
export const widgetStyles = `
:host {
  --_accent: var(--solr-chatbot-accent, #0b5cad);
  --_accent-text: var(--solr-chatbot-accent-text, #ffffff);
  --_background: var(--solr-chatbot-background, #ffffff);
  --_text: var(--solr-chatbot-text, #1a1a1a);
  --_muted: var(--solr-chatbot-muted, #4a4a4a);
  --_border: var(--solr-chatbot-border, #6b6b6b);
  --_error: var(--solr-chatbot-error, #a4161a);
  --_focus: var(--solr-chatbot-focus, var(--_accent));
  --_font: var(--solr-chatbot-font, inherit);
  --_spacing: var(--solr-chatbot-spacing, 1rem);
  --_radius: var(--solr-chatbot-radius, 0.5rem);
  --_spinner-size: var(--solr-chatbot-spinner-size, 1em);
  --_spinner-color: var(--solr-chatbot-spinner-color, var(--_accent));
  position: fixed;
  right: var(--_spacing);
  bottom: var(--_spacing);
  z-index: var(--solr-chatbot-z-index, 1000);
  font-family: var(--_font);
  color: var(--_text);
}
*, *::before, *::after {
  box-sizing: border-box;
}
[hidden] {
  display: none !important;
}
button {
  min-width: 2.75rem;
  min-height: 2.75rem;
  padding: 0.5rem 1rem;
  border: 2px solid var(--_accent);
  border-radius: var(--_radius);
  background: var(--_background);
  color: var(--_accent);
  font: inherit;
  cursor: pointer;
}
button.primary {
  background: var(--_accent);
  color: var(--_accent-text);
}
:focus-visible {
  outline: 3px solid var(--_focus);
  outline-offset: 2px;
}
.launcher {
  display: block;
  margin-left: auto;
}
.panel {
  display: flex;
  flex-direction: column;
  width: min(26rem, calc(100vw - 2 * var(--_spacing)));
  max-height: calc(100vh - 5rem - 2 * var(--_spacing));
  margin-bottom: 0.5rem;
  border: 1px solid var(--_border);
  border-radius: var(--_radius);
  background: var(--_background);
  box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, 0.25);
  overflow: hidden;
}
.header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem var(--_spacing);
  border-bottom: 1px solid var(--_border);
}
.title {
  flex: 1 1 10rem;
  margin: 0;
  font-size: 1.1rem;
}
.messages {
  flex: 1 1 auto;
  margin: 0;
  padding: var(--_spacing);
  overflow-y: auto;
  list-style: none;
}
.message {
  margin: 0 0 var(--_spacing);
  overflow-wrap: anywhere;
}
.message p {
  margin: 0;
  white-space: pre-wrap;
}
.question p {
  font-weight: bold;
}
.error p {
  color: var(--_error);
}
.sources {
  margin-top: 0.5rem;
  color: var(--_muted);
}
.sources ol {
  margin: 0.25rem 0 0;
  padding-left: 1.25rem;
}
.sources a {
  display: block;
  min-height: 1.5rem;
  padding: 0.125rem 0;
  color: var(--_accent);
}
.message .status {
  display: flex;
  align-items: center;
  gap: 0.5em;
  color: var(--_muted);
  font-style: italic;
}
.spinner {
  flex: none;
  width: var(--_spinner-size);
  height: var(--_spinner-size);
  border: calc(var(--_spinner-size) / 6) solid var(--_spinner-color);
  border-right-color: transparent;
  border-radius: 50%;
  animation: solr-chatbot-spin 0.8s linear infinite;
}
@keyframes solr-chatbot-spin {
  to {
    transform: rotate(360deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .spinner {
    border-right-color: var(--_spinner-color);
    animation: none;
  }
}
.message .notice {
  margin-top: 0.5rem;
  color: var(--_muted);
  font-size: 0.9em;
}
.form {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  padding: 0.5rem var(--_spacing) var(--_spacing);
  border-top: 1px solid var(--_border);
}
.form label {
  flex: 1 1 100%;
}
.form textarea {
  flex: 1 1 12rem;
  min-height: 2.75rem;
  padding: 0.5rem;
  border: 1px solid var(--_border);
  border-radius: var(--_radius);
  background: var(--_background);
  color: var(--_text);
  font: inherit;
  resize: vertical;
}
.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  padding: 0;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
`;

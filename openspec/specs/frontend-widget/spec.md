# frontend-widget Specification

## Purpose

The default, accessible chat user interface shipped with the extension, built on the frontend client and
replaceable by any custom interface.

## Requirements

### Requirement: Native custom element without dependencies

The widget SHALL be a native custom element `<solr-chatbot>` without runtime dependencies other than the frontend
client.

#### Scenario: Widget on a page

- **WHEN** the site setting loads the widget
- **THEN** the page contains a working `<solr-chatbot>` element and no third-party JavaScript library is loaded

### Requirement: Loading modes

A site setting SHALL decide whether the page loads the widget, only the client, or no JavaScript of the extension.

#### Scenario: Client only

- **WHEN** the site setting is "client only"
- **THEN** the client module is loaded and no `<solr-chatbot>` element is rendered

#### Scenario: Nothing

- **WHEN** the site setting is "none"
- **THEN** the page loads no JavaScript of the extension

### Requirement: Safe rendering of answers

The widget SHALL render answers and source titles as text, never as HTML, and render sources as links to their
URLs. The sources SHALL be an ordered list numbered with the `id` of each source, so a citation `[n]` in the answer
matches the list item "n.".

#### Scenario: Markup in an answer

- **WHEN** an answer contains `<img src=x onerror=alert(1)>`
- **THEN** the text is shown literally and no element is created from it

#### Scenario: Sources

- **WHEN** an answer arrives with two sources
- **THEN** the widget lists both titles as links to their anchored URLs

#### Scenario: Numbered sources

- **WHEN** an answer citing only `[2]` arrives with the source of `id` 2
- **THEN** the widget lists that source as item number 2

### Requirement: Accessibility

The widget SHALL conform to WCAG 2.2 level AA. It SHALL be fully operable by keyboard, move focus predictably when
opened and closed, announce streamed answers through an `aria-live` region without announcing every token, keep
visible focus indicators, and respect the visitor's reduced motion and contrast preferences.

#### Scenario: Keyboard only

- **WHEN** a visitor opens the widget, types a question and sends it using only the keyboard
- **THEN** the question is sent and focus stays in the input field

#### Scenario: Closing returns focus

- **WHEN** a visitor closes the widget with Escape or the close button
- **THEN** focus returns to the element that opened it

#### Scenario: Screen reader

- **WHEN** an answer finishes streaming
- **THEN** the complete answer is announced once by the live region, and before it each status of the endpoint is
  announced once, never a token

#### Scenario: Automated check

- **WHEN** the acceptance suite opens the widget, asks a question and shows an answer with sources
- **THEN** an axe-core scan of the widget for the WCAG 2.0, 2.1 and 2.2 A and AA rules (axe tags `wcag2a`, `wcag2aa`,
  `wcag21a`, `wcag21aa`, `wcag22aa`) reports no violations

#### Scenario: Zoom and reflow

- **WHEN** the page is zoomed to 400 % at a viewport width of 1280 CSS pixels
- **THEN** the widget content reflows without horizontal scrolling and without loss of function

#### Scenario: Focus not obscured (WCAG 2.2, 2.4.11)

- **WHEN** the widget is open as an overlay and a visitor moves focus through the page behind it with the keyboard
- **THEN** no focused page element is entirely hidden by the widget, or the widget closes or moves out of the way

#### Scenario: Target size (WCAG 2.2, 2.5.8)

- **WHEN** the widget shows its launcher, send, close and source link targets
- **THEN** each target is at least 24 by 24 CSS pixels or has the required spacing

#### Scenario: No dragging required (WCAG 2.2, 2.5.7)

- **WHEN** the widget offers to move or resize its panel
- **THEN** the same is possible without a dragging movement

#### Scenario: Redundant entry (WCAG 2.2, 3.3.7)

- **WHEN** sending a question fails with an error or `busy`
- **THEN** the question stays in the input field, so the visitor does not have to type it again

#### Scenario: Reduced motion

- **WHEN** the visitor's system requests reduced motion
- **THEN** the widget opens and closes without animation

#### Scenario: Labels in the site language

- **WHEN** the widget is shown on a page in English
- **THEN** all labels, button names and status messages are English and the widget's `lang` matches the page

### Requirement: Binding notice and busy endpoint

The widget SHALL show the `notice` of an answer below its sources, also when the conversation is shown again, and
SHALL tell the visitor to try again shortly when the endpoint is `busy`.

#### Scenario: Answer with notice

- **WHEN** an answer arrives with sources and a notice
- **THEN** the notice is shown as text below the sources of that answer

#### Scenario: Busy endpoint

- **WHEN** the endpoint rejects a question as `busy`
- **THEN** the widget shows "Many questions at the moment, please try again shortly." in the language of the page
  and keeps the question in the input field

### Requirement: Theming

The widget SHALL expose its colours, spacing and fonts as CSS custom properties and its main parts through
`::part()`.

#### Scenario: Site colours

- **WHEN** a site sets `--solr-chatbot-accent` on the element
- **THEN** the widget uses that colour for its accent elements

### Requirement: Launcher while the panel is open

The widget SHALL hide its launcher while the panel is open and show it again when the panel closes. Closing with
Escape or the close button SHALL return focus to the launcher.

#### Scenario: Panel opened

- **WHEN** a visitor opens the widget with the launcher
- **THEN** the launcher is hidden and focus is in the input field

#### Scenario: Panel closed

- **WHEN** a visitor closes the widget with Escape
- **THEN** the launcher is visible again and has focus

### Requirement: Progress while an answer is found

The widget SHALL show the latest `status` of a pending answer as a short label in the answer bubble, in the language
of the page, next to a spinner hidden from assistive technology, until the first token replaces both. The spinner
SHALL stand still when the visitor's system requests reduced motion and SHALL be a part sites can restyle or hide. The
live region SHALL announce each status once, never a token.

#### Scenario: Searching, then writing

- **WHEN** a visitor sends a question and the endpoint reports `searching`, then `writing`
- **THEN** the pending answer shows "Searching the website …", then "Writing the answer …", and the first token
  replaces the label

#### Scenario: German page

- **WHEN** the widget is shown on a page in German and the endpoint reports `searching`
- **THEN** the pending answer shows "Suche auf der Website …"

#### Scenario: Reduced motion

- **WHEN** the visitor's system requests reduced motion
- **THEN** the spinner next to the status label stands still

#### Scenario: Spinner ends with the wait

- **WHEN** the first token arrives, the answer fails or the visitor stops it
- **THEN** the spinner is gone

### Requirement: Scrolling of the message list

The widget SHALL scroll its message list and never the page. It SHALL show the end of the list, but never scroll
further than to the top of the latest question. A complete answer SHALL be completed in place, without removing and
adding it again.

#### Scenario: Streaming answer

- **WHEN** an answer streams below its question
- **THEN** the list follows the end of the answer as long as the question stays visible at the top

#### Scenario: Long answer

- **WHEN** an answer longer than the message list is complete
- **THEN** its question is still visible at the top of the list and the page has not scrolled

#### Scenario: Next question

- **WHEN** a visitor sends a question below a long earlier answer and its own answer is long
- **THEN** the new question is at the top of the message list

#### Scenario: Reload

- **WHEN** a conversation of several questions with long answers is shown again after a reload and the panel is opened
- **THEN** the last question is at the top of the message list

### Requirement: Labels in the form of address

The widget SHALL show the labels that address the visitor in the form of address of the site setting
`solrChatbot.addressForm`: the input label, the error, the rate limit and the busy message. Labels without a
distinction stay the same in both forms.

#### Scenario: Formal German page

- **WHEN** the widget is shown on a German page of a site with the default address form
- **THEN** the input is labelled "Ihre Frage" and the busy message reads "Gerade gibt es viele Fragen. Bitte
  versuchen Sie es gleich noch einmal."

#### Scenario: Informal German page

- **WHEN** the widget is shown on a German page of a site with the address form `informal`
- **THEN** the input is labelled "Deine Frage", the busy message reads "Gerade gibt es viele Fragen. Bitte versuche
  es gleich noch einmal." and the notice of an answer reads "Verbindlich sind die verlinkten Seiten. Bitte prüfe
  Termine, Fristen und Gebühren dort."

#### Scenario: Informal English page

- **WHEN** the widget is shown on an English page of a site with the address form `informal`
- **THEN** every label is the same as with the formal address form

# frontend-widget Delta

## MODIFIED Requirements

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

## ADDED Requirements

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

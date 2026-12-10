# Spec Delta

## Purpose

The default, accessible chat user interface shipped with the extension, built on the frontend client and
replaceable by any custom interface.

## ADDED Requirements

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
URLs.

#### Scenario: Markup in an answer

- **WHEN** an answer contains `<img src=x onerror=alert(1)>`
- **THEN** the text is shown literally and no element is created from it

#### Scenario: Sources

- **WHEN** an answer arrives with two sources
- **THEN** the widget lists both titles as links to their anchored URLs

### Requirement: Accessibility

The widget SHALL be fully operable by keyboard, move focus predictably when opened and closed, and announce
streamed answers through an `aria-live` region.

#### Scenario: Keyboard only

- **WHEN** a visitor opens the widget, types a question and sends it using only the keyboard
- **THEN** the question is sent and focus stays in the input field

#### Scenario: Screen reader

- **WHEN** an answer finishes streaming
- **THEN** the complete answer is announced once by the live region

### Requirement: Theming

The widget SHALL expose its colours, spacing and fonts as CSS custom properties and its main parts through
`::part()`.

#### Scenario: Site colours

- **WHEN** a site sets `--solr-chatbot-accent` on the element
- **THEN** the widget uses that colour for its accent elements

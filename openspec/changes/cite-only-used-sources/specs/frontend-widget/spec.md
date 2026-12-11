# frontend-widget Delta

## MODIFIED Requirements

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

## ADDED Requirements

### Requirement: Launcher while the panel is open

The widget SHALL hide its launcher while the panel is open and show it again when the panel closes. Closing with
Escape or the close button SHALL return focus to the launcher.

#### Scenario: Panel opened

- **WHEN** a visitor opens the widget with the launcher
- **THEN** the launcher is hidden and focus is in the input field

#### Scenario: Panel closed

- **WHEN** a visitor closes the widget with Escape
- **THEN** the launcher is visible again and has focus

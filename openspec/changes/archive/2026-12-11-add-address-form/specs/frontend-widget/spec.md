# Delta for frontend-widget

## ADDED Requirements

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

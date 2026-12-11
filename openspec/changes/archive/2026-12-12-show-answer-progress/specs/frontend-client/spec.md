# frontend-client Delta

## ADDED Requirements

### Requirement: Progress status

The client SHALL emit a `status` event with the `code` of every `status` object of the response stream, so a user
interface can show what the endpoint is doing before the first token arrives.

#### Scenario: Status before the answer

- **WHEN** the endpoint streams the `status` objects `searching` and `writing` before the first `token`
- **THEN** the client emits two `status` events with these codes, in order, before the first `token` event

#### Scenario: Status is not part of the answer

- **WHEN** an answer with `status` objects is complete
- **THEN** neither the `done` event nor the stored answer contains the status

# Proposal

## Why

Testing the widget on a real site showed two problems. After sending a question, the question was not visible: the
streamed answer never scrolled, and when the answer was complete the widget removed it, added it again and aligned its
bottom edge, so a long answer pushed the question and its own beginning out of view. And the first token of an answer
takes 6 to 15 seconds with a small local model. During that time the widget showed an empty bubble, so visitors could
not tell whether anything was happening. A made-up "thinking" text would not be honest; the endpoint knows what it is
doing and can say so.

## What Changes

- The stream gets a `status` event with a `code`: `searching` before the site's content is searched, `writing` before
  the chat model is asked. Clients that do not know the type ignore it, as before.
- The client emits a `status` DOM event for it.
- The widget shows the status as a short label in the pending answer, next to a CSS spinner that stands still for
  reduced motion and can be restyled or hidden as a part, and announces it through its live region. The first token replaces the label. The labels are
  overridable like every other label.
- The widget scrolls its message list, never the page: a sent question moves to the top of the list, the streamed
  answer is followed only until the question would leave the top edge, and a complete answer keeps the position. A
  conversation shown again after a reload is scrolled to its last question.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chat-api`: the `status` event of the stream.
- `frontend-client`: the `status` event of the client.
- `frontend-widget`: the progress label and the scrolling of the message list.

## Impact

- `StreamEventEncoder`, `ChatService`, the client, the widget element, its labels, styles and TypoScript labels.
- The stream starts with one or two `status` objects. Custom clients that ignore unknown types, as the API contract
  requires, keep working unchanged.

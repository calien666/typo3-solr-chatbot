# Proposal: add-address-form

## Why

The chatbot addresses German visitors with the formal "Sie": the model tends to it by itself, and the shipped German
labels of the widget and the binding notice are written that way. Sites that say "Du" to their visitors cannot
change this without replacing every label. Universities increasingly say "Du" to prospective students, so a
chatbot that switches to "Sie" breaks the tone of their site.

## What Changes

- New site setting `solrChatbot.addressForm` with the values `formal` (default) and `informal`.
- The answer prompt tells the chat model which form of address to use. The instruction is language-neutral and only
  applies where the language of the answer distinguishes a formal and an informal address (German "Sie"/"du",
  French "vous"/"tu"); English answers do not change.
- With `informal`, an `LLL:` reference used as notice text is first resolved with `.informal` appended to its key,
  falling back to the reference itself. The shipped notice gets an informal German variant. The default "no answer"
  text is resolved the same way; it reads the same in both forms and gets no variant.
- With `informal`, the widget labels that address the visitor (`input`, `error`, `rateLimited`, `busy`) are filled
  from informal label variants. The JavaScript is unchanged: it already takes every label from the TypoScript of
  the site set.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `chat-api`: the prompt and the notice follow the form of address of the site.
- `frontend-widget`: the widget labels follow the form of address of the site.

## Impact

- `ChatConfiguration` gets the address form, read by `ChatConfigurationFactory`; `ChatSettingsFactory` resolves the
  informal label variants; `PromptBuilder::answerMessages()` takes the `ChatConfiguration` instead of the system
  prompt alone, so further chat settings reach the prompt without exceeding five parameters.
- New label units `notice.informal` and `widget.*.informal`; a TypoScript condition of the site set switches the
  widget to them.
- Unchanged: the default behaviour. A site without the setting is addressed formally, as before; the prompt gains
  one sentence saying so.
- Out of scope: other forms of address, and informal variants of labels an integrator replaced.

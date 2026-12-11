# Tasks

## 1. Configuration

- [x] 1.1 Unit tests first, then `AddressForm`, the address form in `ChatConfiguration` and
      `ChatConfigurationFactory`, including the rejection of unknown values
- [x] 1.2 Functional test first, then the site setting `solrChatbot.addressForm` in `settings.definitions.yaml` with
      its labels

## 2. Prompt and texts

- [x] 2.1 Unit tests first, then the address form instruction of `PromptBuilder::answerMessages()`
- [x] 2.2 Functional test first: the prompt sent to Ollama over WireMock carries the informal instruction
- [x] 2.3 Functional tests first, then the `.informal` variants of `LLL:` references in `ChatSettingsFactory` and
      the informal German notice

## 3. Widget

- [x] 3.1 Acceptance tests first, then the informal widget labels and the TypoScript condition of the site set

## 4. Documentation

- [x] 4.1 `INTEGRATOR.md` and `Documentation/`: the setting as `confval`, informal label variants

## 5. Completion

- [x] 5.1 All lanes of the AGENTS.md definition of green pass
- [x] 5.2 `openspec validate add-address-form --strict` passes
- [x] 5.3 Archive with `openspec archive add-address-form --yes` and commit the result

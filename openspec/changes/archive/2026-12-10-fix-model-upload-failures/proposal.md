# Proposal

## Why

`solr-chatbot:model:upload` has two failure modes that leave an administrator without a usable answer:

- Solr's model store refuses to store a model under a name that already exists, so the command removes the old
  `language-models` model before it stores the new one. When storing then fails, the core has no model at all and
  every chunk written afterwards gets no vector, but the command only says that storing failed.
- When a core cannot be reached, the HTTP client's exception escapes the command: it aborts with a stack trace and
  never tries the remaining cores of the site.

## What Changes

- A failed upload after the old model was removed fails the command with a message that names the core, says that it
  has no model now and that the upload must be repeated.
- An unreachable core fails the command for that core only; the command continues with the remaining cores and exits
  with a non-zero code.
- An integration test documents that Solr 10.0 refuses a second model of the same name, which is why the old model
  has to be removed first.

## Capabilities

### Modified Capabilities

- `embedding-model`: failure scenarios of the model upload.

## Impact

`ModelStoreClient`, `UploadModelCommand`, two exception classes. No configuration or API change.

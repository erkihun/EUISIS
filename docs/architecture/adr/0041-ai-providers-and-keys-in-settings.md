# ADR 0041: More AI providers, and the key in System Settings

- Status: accepted; built
- Date: 2026-11-29
- Owner request: "make support other models and make functional end to end",
  on the AI Provider setting that offered only None, an OpenAI-compatible
  endpoint and Anthropic, with the key and endpoint readable only from the
  server environment.
- Supersedes part of decision D-7 in `docs/intelligence-architecture.md`
  ("configured only from the environment"). Decided under the delegated
  owner-decision rule.

## Decision

1. **Providers.** `AiProviderCatalog` lists OpenAI, Anthropic, Google Gemini,
   Azure OpenAI, Mistral AI, DeepSeek, Groq, OpenRouter, Ollama and "other
   OpenAI-compatible server". Two wire protocols cover them: the OpenAI
   `/chat/completions` shape (`OpenAiCompatibleProvider`) and the Anthropic
   Messages API (`AnthropicProvider`). Each catalog entry carries its default
   endpoint, auth header (`Authorization: Bearer`, Azure's `api-key`,
   Anthropic's `x-api-key`), token parameter and whether a key is required.
2. **Key, endpoint and model in System Settings › Intelligence.** The key is a
   `password` field stored encrypted (like the SMS and Telegram keys), never
   sent to the page; the page shows only "Set / Not set" and where it came
   from. Each of key, endpoint and model resolves settings → that provider's
   environment variables (`INTELLIGENCE_<PROVIDER>_*`) → the catalog's default
   endpoint (`AiProviderFactory`). The old `INTELLIGENCE_AI_*` and
   `INTELLIGENCE_ANTHROPIC_*` variables keep working.
   *Why:* the owner asked for the feature to work end to end from the screen;
   the platform already keeps other provider secrets encrypted in settings,
   and the server environment stays available for operators who prefer it.
3. **A key never follows a provider change.** Saving a different provider
   without typing a new key removes the saved key, so a key issued by one
   company is never sent to another.
4. **Endpoints.** https always. Plain http only for Ollama and the custom
   provider, and only to this machine, `*.local`, or a private-range address;
   link-local addresses (cloud metadata) are refused. TLS verification is
   never switched off (`VerifiesTls`).
5. **No model names in code.** Model names change every few months (in
   November 2026 OpenAI documents `gpt-5.6`/`gpt-6`, Gemini `gemini-3.8-*`).
   "Load models" asks the saved provider for its list (`GET …/models`) and
   fills the Model field from it.
6. **Parameter differences.** OpenAI and Azure get `max_completion_tokens`
   and `reasoning_effort: low`; the others `max_tokens`. When a model answers
   400 naming `reasoning_effort`, `temperature`, `max_tokens` or
   `max_completion_tokens`, the request is sent again with that parameter
   dropped or renamed (at most three times). Retries otherwise happen only for
   transport errors, 429 and 5xx — never for a refused key.
7. **Test connection.** System Settings › Intelligence has a "Test
   connection" button (permission `system-settings.manageIntelligence`): it
   lists the models, then asks the chosen model for a one-word reply. It
   works while AI is still off, sends no platform data, closes the circuit
   breaker on success, is audited, and is recorded as an AI run with feature
   `connection_test`. A provider error is shown with the provider's own
   message, with the key removed.

Unchanged: the gateway's authorise → minimise → redact → classify → send →
validate → record pipeline, the outbound data classes, the daily cap and the
circuit breaker.

## Code

`app/Services/Intelligence/AI/{AiProviderCatalog,AiProviderFactory,AiGateway}.php`,
`Providers/{OpenAiCompatibleProvider,AnthropicProvider,SendsProviderRequests}.php`,
`SystemSettingController::{updateIntelligence,testAi,aiModels}`,
`resources/js/Components/settings/AiInEffect.tsx`,
`tests/Feature/Intelligence/AiProvidersTest.php`.

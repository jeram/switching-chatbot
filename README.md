# Assignment 2 — Live Context Switching Chatbot

Vanilla PHP + Vue.js demo for the hiring assignment.

## What it demonstrates

- **Single active session** — chat history stored in `data/session.json` and preserved across context switches
- **OpenAI Conversations API** — durable `conversation_id` stores the full thread server-side
- **OpenAI Responses API** — generates replies with tool calling inside the same conversation
- **Session memory** — follow-up questions like “What did I just ask?” use prior turns
- **Live context switching** — context changes without resetting the conversation

### Expected demo flow

1. Initial context: `My favorite color is red.`
2. Ask: `What is my favorite color?` → tool output: `Red`
3. Ask: `What did I just ask you?` → should reference the prior question (session memory)
4. Click **Switch context**
5. New context: `My favorite food is green apples because I love green.`
6. Ask again → tool output: `Green` (same conversation, full history visible)

## Requirements

- PHP 7.4+
- `curl` extension enabled
- OpenAI API key

## Setup (local)

```bash
cd assignment-2-demo
cp .env.example .env
# add your OPENAI_API_KEY to .env

php -S localhost:8000 -t public public/router.php
```

Open: http://localhost:8000

## Production deploy

Upload the **full project**. Point the web server document root to `public/`:

```
assignment-2-demo/
├── .env                 ← single env file (not web-accessible)
├── config.php
├── includes/
├── data/                ← writable; session.json created at runtime
└── public/              ← document root
    ├── index.html
    ├── api.php
    └── router.php
```

On the server:

```bash
cp .env.example .env
# edit .env and add OPENAI_API_KEY
chmod 775 data
```

Test API:

```
https://your-domain.com/api.php?action=state
```

## API endpoints

- `GET /api.php?action=state` — current context + chat history
- `POST /api.php?action=switch-context` — switch live context, keep history
- `POST /api.php?action=chat` — `{ "message": "..." }`
- `POST /api.php?action=reset` — clear session

## Project structure

```
assignment-2-demo/
├── .env.example
├── config.php
├── includes/
│   ├── bootstrap.php
│   ├── ChatService.php
│   ├── ContextManager.php
│   ├── OpenAIClient.php
│   └── SessionStore.php
├── data/session.json
└── public/
    ├── index.html
    ├── api.php
    └── router.php
```

## Notes for reviewer

- Uses **OpenAI Conversations API** (`POST /v1/conversations`) for durable session state.
- Uses **OpenAI Responses API** (`POST /v1/responses`) with `conversation` for multi-turn memory.
- `conversation_id` is stored locally in `data/session.json`.
- Context is injected via `instructions` on each response and a developer message is appended on context switch.
- Tool execution uses `get_context_keyword`, with outputs submitted back through the same conversation.

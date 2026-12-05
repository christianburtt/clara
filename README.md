# Clara T. — Data Analysis Agent

Clara T. (a nod to _clarity_) is an AI data analyst. Upload a CSV or Excel file and ask questions about it in plain English. Clara T. runs real queries against your data and answers with charts, tables and short reports.

> **Not affiliated with Clara.com.** This project has no connection to Clara.com or its products. The name is a pun on "clarity".

## How it works

1. **Upload**: you upload a `.csv`, `.xlsx` or `.xls` file (up to 50 MB). Its rows are stored in the database, and an AI classifier labels each column's type. For Excel files, the sheet that shows when the workbook opens is imported; formulas are imported as their results and dates as `YYYY-MM-DD`.
2. **Chat**: Clara T. answers with tools that query the dataset and create charts, tables and reports. These appear on a canvas beside the chat.
3. **Guardrails**:
    - Each message is checked for prompt injection and relevance before it reaches the agent.
    - Numbers in each reply are checked against the query results. If a number can't be traced to the file, Clara T. revises the reply once. Anything still unverified is flagged to you.
4. **Expiry**: uploads and their conversations are deleted 24 hours after upload (`model:prune`, run hourly by the scheduler).

## Stack

- PHP 8.3+ (developed on 8.4), Laravel 13, [Laravel AI SDK](https://github.com/laravel/ai)
- Inertia v3 + Vue 3 + TypeScript, Tailwind CSS v4, Vite+ (`vp`), Wayfinder
- Pest, Pint, Larastan
- MySQL (default) or SQLite

## Requirements

- PHP 8.3+ and Composer
- Node.js 22+ and npm
- MySQL 8+, or SQLite
- API keys:
    - **Anthropic** (`ANTHROPIC_API_KEY`), for the chat agent (default provider)
    - **TypeSafe** (`TYPESAFE_API_KEY`), for classification: column typing on upload and the input guardrail

## Installation

```bash
git clone https://github.com/christianburtt/clara.git
cd clara
cp .env.example .env
```

### 1. Configure the database

**MySQL** (the default in `.env.example`): create the database first. The `DB_*` values in `.env` already point to a local `data_agent` database.

```bash
mysql -u root -e "CREATE DATABASE data_agent"
```

**SQLite**: set `DB_CONNECTION=sqlite` and comment out the other `DB_*` lines in `.env`. An empty `DB_DATABASE=` breaks the connection.

```dotenv
DB_CONNECTION=sqlite
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=data_agent
# DB_USERNAME=root
# DB_PASSWORD=
```

Then create the file:

```bash
touch database/database.sqlite
```

### 2. Add your API keys

```dotenv
ANTHROPIC_API_KEY=sk-ant-...
TYPESAFE_API_KEY=...
```

### 3. Install, migrate and build

```bash
composer run setup
```

This runs `composer install`, generates the app key, runs migrations, installs npm packages and builds the frontend.

### 4. Run it

```bash
composer run dev
```

This starts the app server, queue listener, log tail (Pail) and Vite dev server together. Open <http://localhost:8000>. If you use Laravel Herd, it is also served at `http://<folder-name>.test`.

The dev command does **not** run the scheduler. To test upload expiry locally, run it in another terminal:

```bash
php artisan schedule:work
```

In production, add the usual cron entry for `php artisan schedule:run`.

## Configuration

### Agent settings (`config/clara.php`)

| Variable                 | Default          | Purpose                                          |
| ------------------------ | ---------------- | ------------------------------------------------ |
| `CLARA_AI_PROVIDER`      | `anthropic`      | AI SDK provider for the chat agent               |
| `CLARA_AI_MODEL`         | provider default | Model for the chat agent                         |
| `CLARA_MAX_STEPS`        | `12`             | Max tool calls (queries, charts, etc.) per reply |
| `CLARA_TIMEOUT`          | `120`            | Seconds before a reply times out                 |
| `CLARA_HISTORY_MESSAGES` | `20`             | Earlier messages sent back to the model          |
| `CLARA_VERIFY_FIGURES`   | `true`           | Check figures in replies against query results   |

### Using a different AI provider

The chat agent uses the provider in `CLARA_AI_PROVIDER`. It can be any provider supported by the Laravel AI SDK (OpenAI, Gemini, Groq, Mistral, Ollama, OpenRouter, any OpenAI-compatible API, etc.). Set that provider's API key as well.

If you switch providers, also update the defaults in the AI config so nothing falls back to a provider you have no key for. Publish the config if you don't have it yet:

```bash
php artisan vendor:publish --tag=ai-config
```

Then, in `config/ai.php`:

- set `default` to your provider
- set `default_for_classification` if you aren't using TypeSafe for classification
- add an entry under `providers` if your provider isn't listed, e.g. an `openai-compatible` driver with `url`, `key` and `model`

Run `php artisan config:clear` after changing config.

## Development

```bash
composer run test       # Pint check, PHPStan, then the Pest suite
composer run ci:check   # frontend lint/format + vue-tsc, then everything above
composer run lint       # fix PHP formatting with Pint
npm run check:fix       # fix frontend lint/formatting
```

The tests fake all AI calls, so no API keys are needed to run them.

## License

MIT

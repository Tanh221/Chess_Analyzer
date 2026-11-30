# ChessAnalyzer

A full-stack web app for post-game chess analysis. Import your games, let Stockfish evaluate them move by move in the background, and review the results on an interactive board.

**Live demo:** <https://chess-analyzer-by-tanh.vercel.app>

## Features

- **Game import:** paste PGN text or drop a `.pgn` file (multi-game files are supported), or fetch up to 15 recent games from Chess.com (latest monthly archive) or Lichess by username
- **Background analysis:** a Laravel queue worker runs Stockfish, and the UI polls the API every 2.5 seconds for progress
- **Game review:** centipawn and mate evaluations, evaluation chart, accuracy for each side, best-move arrows and principal variations
- **Move labels:** Book, Brilliant, Critical, Best, Okay, Inaccuracy, Mistake and Blunder, based on heuristics using the change in win probability, the engine's best move and the opening book
- **Opening detection:** matches positions (FEN) against an ECO dictionary, with a fallback to PGN tags
- **Explore Mode:** try alternative moves from any position in a game
- **Analysis Board:** a free board with an evaluation bar, move list and best-move arrows
- **Game library:** search by player, filter by analysis status, paginate and delete games
- **Authentication:** Laravel Sanctum with Bearer tokens

## Tech stack

| Layer | Technologies |
| --- | --- |
| Frontend | Vue 3, TypeScript, Vite, Vue Router, Axios |
| Chess UI and charts | vue3-chessboard, chess.js, Chart.js (vue-chartjs) |
| Backend | PHP, Laravel 13, Laravel Sanctum, Laravel Queue (database driver) |
| Engine | Stockfish over UCI (`proc_open`) |
| Database | SQLite or MySQL for local development, PostgreSQL (Neon) for the live demo |
| Deployment | Vercel (frontend), Render with Docker (backend and queue worker) |

## Architecture

```text
Vue SPA  ── REST + Bearer token ──>  Laravel API  ──>  Database
                                                       │      ▲
                                                  jobs │      │ results, progress
                                                       ▼      │
                                                   Queue worker ──> Stockfish
```

Single-position requests from Explore Mode and the Analysis Board run Stockfish directly in the API request, without the queue.

## Project structure

```text
Chess_Analyzer/
├── be/                    # Laravel backend
│   ├── app/
│   │   ├── Http/Controllers/
│   │   ├── Jobs/          # AnalyzeGameJob
│   │   ├── Models/
│   │   └── Services/      # analysis, Stockfish, PGN parsing, game import
│   ├── config/            # includes the ECO opening dictionary
│   ├── database/migrations/
│   ├── routes/api.php
│   ├── Dockerfile
│   └── start.sh           # migrations, queue worker and web server
└── fe/                    # Vue frontend
    └── src/
        ├── api/
        ├── components/
        ├── composables/
        ├── router/
        └── views/
```

## Getting started

### Prerequisites

- PHP 8.3 or later, with the extensions your database needs
- Composer
- Node.js `^22.18.0` or `>=24.12.0`
- A [Stockfish](https://stockfishchess.org/download/) binary for your system
- SQLite or MySQL

### 1. Clone

```bash
git clone https://github.com/Tanh221/Chess_Analyzer.git
cd Chess_Analyzer
```

### 2. Add Stockfish

The binary is not included in the repository. Place it at:

- Windows: `be/bin/stockfish.exe`
- Linux and macOS: `be/bin/stockfish` (then run `chmod +x be/bin/stockfish`)

If it is installed elsewhere, set `STOCKFISH_PATH` in `be/.env` to its **absolute path**.

### 3. Set up the backend

```bash
cd be
composer install
cp .env.example .env
php artisan key:generate
```

Add these values to `be/.env`:

```env
FRONTEND_URL=http://localhost:5173
# Must be longer than the 300-second analysis job timeout
DB_QUEUE_RETRY_AFTER=330
```

SQLite is the default database. To use MySQL, create a database, then set:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=chess_analyzer
DB_USERNAME=your_db_user
DB_PASSWORD=
```

Create the tables. With SQLite, accept the prompt to create the database file if it appears.

```bash
php artisan migrate
```

### 4. Set up the frontend

From the project root:

```bash
cd fe
npm install
```

The frontend uses `http://localhost:8000` as the API URL by default. To change it, create `fe/.env`:

```env
VITE_API_URL=http://localhost:8000
```

### 5. Run

Use three terminals, each starting from the project root.

```bash
# Terminal 1: API server
cd be
php artisan serve
```

```bash
# Terminal 2: queue worker (required for full-game analysis)
cd be
php artisan queue:work --timeout=300
```

```bash
# Terminal 3: frontend
cd fe
npm run dev
```

Open <http://localhost:5173>.

## API overview

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| POST | `/api/auth/register` | No | Create an account |
| POST | `/api/auth/login` | No | Log in and receive a token |
| POST | `/api/auth/logout` | Yes | Revoke the current token |
| GET | `/api/auth/me` | Yes | Get the current user |
| GET | `/api/external-games` | No | Fetch recent Chess.com or Lichess games |
| GET, POST | `/api/games` | Yes | List games or save a PGN |
| GET, DELETE | `/api/games/{game}` | Yes | View or delete a game |
| POST | `/api/games/{game}/analyses` | Yes | Queue an analysis |
| GET | `/api/analyses/{analysis}` | Yes | Get progress and move evaluations |
| GET | `/api/analyses/{analysis}/events` | Yes | Progress stream (SSE), not yet used by the frontend |
| POST | `/api/evaluate-fen` | Yes | Evaluate a single position |

Authenticated requests need the header `Authorization: Bearer <token>`.

## Known limitations

- Automated tests currently consist of the default Laravel examples.
- The live demo runs the web server (`php artisan serve`) and the queue worker in one container, which is not intended for heavy traffic.
- Move labels and accuracy are this project's own estimates and may differ from those on other chess sites.

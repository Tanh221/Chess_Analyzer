# ChessAnalyzer Post-Game Analysis Workstation

Nền tảng phân tích ván cờ vua tự động kết hợp **Stockfish Engine**, nhận
diện khai cuộc **ECO**, chế độ thử biến hóa trực tiếp (**Explore Mode**)
và bàn cờ nghiên cứu tự do (**Analysis Board**).

------------------------------------------------------------------------

## Tính năng chính

-   **Import ván cờ đa nguồn:**
    -   Kéo thả file `.pgn` hoặc dán trực tiếp chuỗi PGN (hỗ trợ file
        chứa nhiều ván đấu, tự động kiểm tra tính hợp lệ của nước đi
        bằng `chess.js`).
    -   Đồng bộ nhanh **15 ván gần nhất** trực tiếp qua username từ
        **Chess.com** và **Lichess** Public API.
-   **Phân tích chuyên sâu bằng Stockfish (Asynchronous Queue + SSE):**
    -   Chạy tiến trình phân tích ngầm qua Laravel Queue Worker và cập
        nhật tiến độ thời gian thực lên giao diện qua **Server-Sent
        Events (SSE)**.
    -   Tính điểm lợi thế (Centipawn & Mate-in-N), tỷ lệ thắng (Win
        Probability), độ chính xác tổng thể (**Accuracy %** cho Trắng và
        Đen), cùng mũi tên gợi ý nước đi tốt nhất (**Best Move**) và
        chuỗi biến hóa (**PV**).
    -   Tự động phân loại chất lượng từng nước đi: `📖 Book`,
        `!! Brilliant`, `! Critical`, `★ Best`, `✓ Okay`,
        `?! Inaccuracy`, `? Mistake`, `?? Blunder`.
-   **Nhận diện khai cuộc ECO theo thế cờ (FEN-based):**
    -   So khớp thế cờ FEN thông qua từ điển khai cuộc ECO
        (`config/eco_openings.php`).
-   **Explore Mode:**
    -   Kéo quân tự do tại bất kỳ nước đi nào trong ván đấu để thử
        nghiệm biến hóa mới.
-   **Analysis Board (Bàn cờ nghiên cứu tự do `/board`):**
    -   Bàn cờ nghiên cứu tự do kèm thanh Eval Bar dọc thời gian thực,
        biên bản tự động ghi nhận nước đi, phím tắt `←` để hoàn tác nước
        đi và mũi tên gợi ý nước tối ưu.
-   **Quản lý thư viện & Xác thực:**
    -   Đăng ký / đăng nhập bảo mật bằng **Laravel Sanctum** (SPA
        Cookie-based Authentication).
    -   Tìm kiếm kỳ thủ, lọc theo trạng thái phân tích và phân trang
        thông minh (`1, 2, 3, 4, 5, ...`).

------------------------------------------------------------------------

## Công nghệ sử dụng

  -----------------------------------------------------------------------
  Thành phần                          Công nghệ / Thư viện
  ----------------------------------- -----------------------------------
  **Frontend**                        Vue 3 (`<script setup lang="ts">`),
                                      TypeScript, Vite, Vue Router, Axios

  **Giao diện bàn cờ & Biểu đồ**      `vue3-chessboard`, `chess.js`,
                                      `chart.js` (`vue-chartjs`)

  **Backend**                         PHP 8.2+, Laravel 11, Laravel
                                      Sanctum, Laravel Queue (Database
                                      driver)

  **Chess Engine**                    Stockfish UCI Binary (giao tiếp
                                      trực tiếp qua tiến trình
                                      `proc_open`)

  **Cơ sở dữ liệu**                   MySQL / MariaDB / SQLite
  -----------------------------------------------------------------------

------------------------------------------------------------------------

## Cấu trúc thư mục

``` text
Chess_Analyzer/
├── be/                                 # Backend Laravel 11
│   ├── app/
│   │   ├── Http/Controllers/           # AuthController, GameController, AnalysisController...
│   │   ├── Jobs/                       # AnalyzeGameJob (chạy Stockfish nền)
│   │   ├── Models/                     # User, Game, Analysis, MoveEval
│   │   └── Services/                   # GameAnalyzer, StockfishService, PgnParser, ChessBoard
│   ├── config/
│   │   └── eco_openings.php            # Từ điển khai cuộc ECO chuẩn
│   ├── database/migrations/            # Schema bảng users, games, analyses, move_evals
│   ├── routes/api.php                  # Định nghĩa toàn bộ REST API & SSE stream
│   └── bin/                            # Nơi người dùng tự đặt Stockfish binary
│       └── .gitkeep
│
└── fe/                                 # Frontend Vue 3 + TypeScript
    └── src/
        ├── api/axios.ts                # Cấu hình Axios + CSRF Sanctum
        ├── components/AppLayout.vue    # Sidebar điều hướng & khung giao diện chung
        ├── composables/                # Tách biệt toàn bộ logic & state khỏi UI
        │   ├── useAuthForm.ts
        │   ├── useBoardSandbox.ts
        │   ├── useDashboard.ts
        │   └── useGameAnalysis.ts
        ├── router/index.ts             # Định tuyến & Navigation Guard
        └── views/                      # Các màn hình chính
            ├── LoginView.vue           # Đăng nhập / Đăng ký
            ├── DashboardView.vue       # Thư viện ván cờ & Import PGN / Chess.com / Lichess
            ├── BoardView.vue           # Analysis Board tự do
            └── AnalysisView.vue        # Chi tiết phân tích ván đấu & Biểu đồ Evaluation
```

------------------------------------------------------------------------

## Hướng dẫn cài đặt & Chạy dự án

### 1. Yêu cầu môi trường

Đảm bảo máy tính đã cài đặt các công cụ và môi trường sau:

  Công cụ                    Phiên bản yêu cầu
  -------------------------- ------------------------------------
  PHP                        \>= 8.2
  Composer                   Latest
  Node.js                    \>= 18
  npm                        Đi kèm Node.js
  MySQL / MariaDB / SQLite   Database
  Stockfish                  Phiên bản phù hợp với hệ điều hành

### 2. Cài đặt Stockfish Chess Engine

Stockfish là chess engine chịu trách nhiệm tính toán, đánh giá thế cờ và
đề xuất nước đi tối ưu trong hệ thống ChessAnalyzer.

Do dung lượng file thực thi lớn, Stockfish **không được lưu trữ trực
tiếp trong Git repository**. Người dùng cần tự tải và cấu hình engine
trước khi sử dụng chức năng phân tích.

**Bước 1: Tải Stockfish**

Truy cập trang tải chính thức:

https://stockfishchess.org/download/

Lựa chọn phiên bản phù hợp với hệ điều hành và kiến trúc CPU của máy
tính:

-   **Windows:** Tải phiên bản Windows.
-   **Linux:** Tải phiên bản Linux.
-   **macOS:** Tải phiên bản macOS tương ứng.

**Bước 2: Giải nén và đặt file thực thi**

Sau khi tải xuống, giải nén file và tìm binary thực thi Stockfish.

Đặt file vào thư mục `be/bin/` của dự án theo cấu trúc sau:

``` text
be/
└── bin/
    ├── stockfish.exe       # Windows
    └── stockfish           # Linux / macOS
```

> **Lưu ý:** Chỉ cần đặt file thực thi tương ứng với hệ điều hành đang
> sử dụng. Không cần tải hoặc đặt cả hai phiên bản.

Đối với Linux/macOS, cấp quyền thực thi cho binary bằng lệnh:

``` bash
chmod +x be/bin/stockfish
```

**Bước 3: Cấu hình đường dẫn Stockfish**

Sau khi đặt binary đúng vị trí, khai báo đường dẫn trong file `be/.env`:

``` env
# Stockfish Engine Configuration

# Windows
STOCKFISH_PATH=bin/stockfish.exe

# Linux / macOS
# STOCKFISH_PATH=bin/stockfish
```

Đường dẫn trên được tính tương đối từ thư mục backend `be/`. Nếu
`StockfishService` yêu cầu đường dẫn tuyệt đối, hãy thay bằng đường dẫn
thực tế trên máy tính.

**Bước 4: Kiểm tra Stockfish**

Mở Terminal tại thư mục gốc dự án và chạy lệnh tương ứng.

Windows:

``` powershell
.\be\bin\stockfish.exe
```

Linux / macOS:

``` bash
./be/bin/stockfish
```

Nếu Stockfish khởi chạy thành công, nhập lệnh UCI sau:

``` text
uci
```

Engine sẽ trả về thông tin nhận diện và các tùy chọn cấu hình. Nhập lệnh
sau để thoát:

``` text
quit
```

> Việc kiểm tra này giúp xác nhận binary có thể thực thi trên máy tính
> trước khi tích hợp với Laravel.

**Hoàn tất!** Stockfish đã sẵn sàng để được sử dụng bởi Backend trong
quá trình phân tích ván cờ.

------------------------------------------------------------------------

### 3. Cài đặt Backend (`be/`)

Di chuyển vào thư mục backend:

``` bash
cd be
```

Cài đặt dependencies:

``` bash
composer install
```

Tạo file cấu hình môi trường và sinh `APP_KEY`:

``` bash
cp .env.example .env
php artisan key:generate
```

Cập nhật thông tin Database, Sanctum, Queue và đường dẫn Stockfish trong
file `be/.env`:

``` env
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=chess_analyzer
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database

# Stockfish Engine Configuration
# Windows:
STOCKFISH_PATH=bin/stockfish.exe

# Linux / macOS:
# STOCKFISH_PATH=bin/stockfish
```

Khởi tạo các bảng trong cơ sở dữ liệu:

``` bash
php artisan migrate
```

------------------------------------------------------------------------

### 4. Cài đặt Frontend (`fe/`)

Di chuyển vào thư mục frontend:

``` bash
cd ../fe
```

Cài đặt dependencies:

``` bash
npm install
```

Tạo file `fe/.env` (nếu chưa có):

``` env
VITE_API_URL=http://localhost:8000
```

------------------------------------------------------------------------

### 5. Khởi chạy toàn bộ hệ thống

Mở **3 cửa sổ Terminal** riêng biệt để chạy đồng thời API Server, Queue
Worker (xử lý Stockfish) và Frontend.

**Terminal 1 --- Laravel API Server:**

``` bash
cd be
php artisan serve
```

**Terminal 2 --- Laravel Queue Worker (bắt buộc để chạy phân tích
Stockfish):**

``` bash
cd be
php artisan queue:work
```

**Terminal 3 --- Vue 3 Dev Server:**

``` bash
cd fe
npm run dev
```

Truy cập ứng dụng tại địa chỉ: **http://localhost:5173**

hoặc là dùng link deploy của mình : **https://chess-analyzer-by-tanh.vercel.app**

------------------------------------------------------------------------

## Danh sách API chính

  -----------------------------------------------------------------------------------
  Method                  Endpoint                            Mô tả
  ----------------------- ----------------------------------- -----------------------
  `GET`                   `/sanctum/csrf-cookie`              Khởi tạo CSRF token cho
                                                              phiên đăng nhập SPA

  `POST`                  `/api/auth/register`                Đăng ký tài khoản mới

  `POST`                  `/api/auth/login`                   Đăng nhập

  `GET`                   `/api/games`                        Lấy danh sách ván cờ đã
                                                              lưu của người dùng

  `POST`                  `/api/games`                        Lưu ván cờ mới từ chuỗi
                                                              PGN & tự động nhận diện
                                                              ECO

  `GET`                   `/api/external-games`               Lấy 15 ván gần nhất từ
                                                              Chess.com / Lichess
                                                              theo username

  `POST`                  `/api/games/{game}/analyses`        Tạo job phân tích
                                                              Stockfish cho ván cờ

  `GET`                   `/api/analyses/{analysis}`          Lấy kết quả phân tích
                                                              chi tiết từng nước đi
                                                              (`move_evals`)

  `GET`                   `/api/analyses/{analysis}/events`   Stream tiến độ phân
                                                              tích thời gian thực qua
                                                              SSE

  `POST`                  `/api/evaluate-fen`                 Chấm điểm tức thì một
                                                              thế cờ FEN bất kỳ
                                                              (Explore & Analysis
                                                              Board)


# Backend (CodeIgniter 4)

API Cùng Đi chạy dưới tiền tố `/api`. Khởi động Docker và frontend: xem README gốc repo và [quickstart](../.specify/specs/001-travel-planner-product/quickstart.md).

## Isolated MySQL tests (T009)

PHPUnit **không** được trỏ vào `travel_planner_db` (database phát triển) hay production. Nhóm kết nối `tests` dùng MySQL 8.4 database `travel_planner_test`.

Tạo database test (Compose đang chạy):

```powershell
docker compose exec -T db sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" < /docker-entrypoint-initdb.d/create-test-db.sql"
```

`create-test-db.sql` nằm ở `database/create-test-db.sql` trên host. Nếu file chưa mount vào container, copy nội dung vào `mysql` client:

```powershell
Get-Content ..\database\create-test-db.sql -Raw | docker compose exec -T db sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\""
```

File SQL chỉ `CREATE DATABASE` / `GRANT` cho `travel_planner_test`, không đụng `travel_planner_db`.

Chạy toàn bộ suite trên máy host (cổng MySQL `3308`):

```powershell
composer test
```

Chỉ kiểm tra cô lập kết nối:

```powershell
vendor\bin\phpunit tests\feature\Database\DatabaseIsolationTest.php
```

Trong `backend/.env`, `database.tests.database` phải khác `database.default.database` và phải chứa chuỗi `test`. Không copy mật khẩu production vào nhóm `tests`.

## Cùng Đi AI

Trợ lý AI trong plan chỉ hiện cho plan Premium và chỉ Trưởng nhóm được chat. `GET/POST /api/ai/plans/{planId}/assistant` trả hội thoại riêng của plan; backend kiểm tra `plan_tier=premium`, quyền Trưởng nhóm và chỉ đưa dữ liệu của chính plan đó cho AI. AI chỉ trò chuyện/gợi ý, không có proposal hoặc thao tác ghi plan. Hội thoại lưu trong `ai_conversations`/`ai_messages`; không gửi chi phí thực tế hoặc dữ liệu thành viên.

Smart Plan là trang riêng, chỉ tạo/lưu lịch trình mới và không chỉnh plan hiện có. Nó gọi `POST /api/ai/planner` với thông tin chuyến đi, nhận lịch trình JSON có ngày, giờ và chi phí ước tính. Smart Plan dùng `AI_PLANNER_MODEL`; trợ lý trong plan dùng `AI_CHAT_MODEL`. Cả hai dùng chung HTTP client 9Router tại backend, không đưa API key sang frontend. Lịch trình mới chỉ lưu khi người dùng bấm lưu: `POST /api/ai/planner/drafts`; các endpoint GET/PUT/DELETE cùng `/api/ai/planner/drafts` yêu cầu đăng nhập và chỉ truy cập bản nháp của tài khoản hiện tại. `GET /api/ai/planner/drafts/{draftId}/conversion` trả danh sách hoạt động và gợi ý ghép chính xác theo tên với danh bạ đã duyệt; `POST /api/ai/planner/drafts/{draftId}/plan` nhận `locations` có `day_number`, `activity_index`, `location_id` cho mọi hoạt động để tạo plan Standard/private. Backend xác minh lại từng location, tạo plan/lịch trình và liên kết `saved_plan_id` trong transaction; thao tác lặp trả lại plan đã tạo, không nhân đôi. Địa điểm, giá và thời gian mở cửa phải được xác minh trước khi đi.

Trong `backend/.env`, cấu hình `AI_PROVIDER=9router`, `AI_BASE_URL`, `AI_API_KEY`, `AI_CHAT_MODEL`, `AI_PLANNER_MODEL` và `FRONTEND_ORIGIN`. Model ID phải khớp ID của combo 9Router `/v1/models` (ví dụ `cungdi-chat` và `cungdi-plan`). API key lấy từ dashboard 9Router, chỉ được đọc ở backend; không đưa khóa vào frontend hoặc commit `.env`. Khi PHP chạy trong Docker Desktop trên Windows còn 9Router chạy trên máy host, dùng `AI_BASE_URL=http://host.docker.internal:20128/v1`. Nếu PHP chạy trực tiếp ngoài Docker thì dùng `http://localhost:20128/v1`. 9Router nhận yêu cầu OpenAI-compatible tại `/chat/completions`; chi phí/hạn mức phụ thuộc provider và tài khoản đã kết nối trong 9Router. Trên production, đặt `CI_ENVIRONMENT=production`, khai báo đúng domain frontend; triển khai 9Router ở mạng mà backend truy cập được, không dùng localhost của máy phát triển.

Máy chạy PHP/Docker cần bật extension `curl`. Frontend dùng biến có sẵn `VITE_API_BASE_URL`; đặt URL API production trong `frontend/.env` khi build production thay vì dùng URL localhost. CORS production chỉ cho phép origin khai báo ở `FRONTEND_ORIGIN`.

Kiểm tra AI:

```powershell
Push-Location backend; vendor\bin\phpunit --filter 'Ai(PlanAssistant|Planner|Draft)ServiceTest'; Pop-Location
Invoke-RestMethod -Method Post http://localhost:8001/api/ai/plans/1/assistant `
  -Headers @{ Authorization = "Bearer <access_token>" } `
  -ContentType 'application/json' `
  -Body '{"message":"Gợi ý cách phân bố thời gian ngày 1","conversation_id":null}'
```

---

# CodeIgniter 4 Application Starter

## What is CodeIgniter?

CodeIgniter is a PHP full-stack web framework that is light, fast, flexible and secure.
More information can be found at the [official site](https://codeigniter.com).

This repository holds a composer-installable app starter.
It has been built from the
[development repository](https://github.com/codeigniter4/CodeIgniter4).

More information about the plans for version 4 can be found in [CodeIgniter 4](https://forum.codeigniter.com/forumdisplay.php?fid=28) on the forums.

You can read the [user guide](https://codeigniter.com/user_guide/)
corresponding to the latest version of the framework.

## Installation & updates

`composer create-project codeigniter4/appstarter` then `composer update` whenever
there is a new release of the framework.

When updating, check the release notes to see if there are any changes you might need to apply
to your `app` folder. The affected files can be copied or merged from
`vendor/codeigniter4/framework/app`.

## Setup

Copy `env` to `.env` and tailor for your app, specifically the baseURL
and any database settings.

## Important Change with index.php

`index.php` is no longer in the root of the project! It has been moved inside the *public* folder,
for better security and separation of components.

This means that you should configure your web server to "point" to your project's *public* folder, and
not to the project root. A better practice would be to configure a virtual host to point there. A poor practice would be to point your web server to the project root and expect to enter *public/...*, as the rest of your logic and the
framework are exposed.

**Please** read the user guide for a better explanation of how CI4 works!

## Repository Management

We use GitHub issues, in our main repository, to track **BUGS** and to track approved **DEVELOPMENT** work packages.
We use our [forum](http://forum.codeigniter.com) to provide SUPPORT and to discuss
FEATURE REQUESTS.

This repository is a "distribution" one, built by our release preparation script.
Problems with it can be raised on our forum, or as issues in the main repository.

## Server Requirements

PHP version 8.2 or higher is required, with the following extensions installed:

- [intl](http://php.net/manual/en/intl.requirements.php)
- [mbstring](http://php.net/manual/en/mbstring.installation.php)

> [!WARNING]
> - The end of life date for PHP 7.4 was November 28, 2022.
> - The end of life date for PHP 8.0 was November 26, 2023.
> - The end of life date for PHP 8.1 was December 31, 2025.
> - If you are still using below PHP 8.2, you should upgrade immediately.
> - The end of life date for PHP 8.2 will be December 31, 2026.

Additionally, make sure that the following extensions are enabled in your PHP:

- json (enabled by default - don't turn it off)
- [mysqlnd](http://php.net/manual/en/mysqlnd.install.php) if you plan to use MySQL
- [libcurl](http://php.net/manual/en/curl.requirements.php) if you plan to use the HTTP\CURLRequest library

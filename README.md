# Attendly — Attendance Management System

A full-stack school attendance platform built with React, Express, MySQL, JWT, and bcrypt. It includes a responsive dashboard, student/class/user management, bulk daily attendance, history, analytics, CSV exports, role-based access, dark mode, and mobile navigation.

## Quick start

Prerequisites: Node.js 20+, npm, and MySQL 8+.

1. Create and seed the database:
   `mysql -u root -p < backend/database/schema.sql`
2. Copy `backend/.env.example` to `backend/.env`, set the database credentials, and replace `JWT_SECRET` with a long random value.
3. Install dependencies: `npm run install:all`
4. Install root development dependency: `npm install`
5. Start both applications: `npm run dev`
6. Open `http://localhost:5173`.

Create user accounts securely after installation; no login credentials are stored in this repository.

For production, build the frontend with `npm run build`, serve `frontend/dist` using a static host/reverse proxy, run the backend with `npm start --prefix backend`, use HTTPS, and use a managed MySQL account with minimum permissions.

## Structure

- `frontend/` — React SPA, routing, Axios API client, responsive UI, Recharts analytics
- `backend/src/` — Express API, authentication, authorization, validation and data access
- `backend/database/schema.sql` — normalized schema, constraints, indexes, and sample data
- `backend/uploads/` — student images (use object storage in horizontally scaled production)

## API

All protected endpoints require `Authorization: Bearer <JWT>`. Admin-only mutations accept roles `admin` and `super_admin`.

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/login` | Authenticate and receive a JWT |
| POST | `/api/logout` | End the client session |
| GET | `/api/me` | Current user profile |
| PUT | `/api/change-password` | Change current password |
| POST | `/api/forgot-password` | Password recovery acknowledgement |
| GET | `/api/dashboard` | Today's summary and monthly analytics |
| GET/POST | `/api/students` | Search/list or create students |
| PUT/DELETE | `/api/students/:id` | Update or remove a student |
| GET/POST | `/api/classes` | List or create classes |
| GET/POST | `/api/attendance` | Filter history or bulk upsert attendance |
| PUT | `/api/attendance/:id` | Update an attendance record |
| GET | `/api/reports` | Student-wise report (`from`, `to`, `classId`) |
| GET/POST | `/api/teachers` | List or create teachers |
| PUT | `/api/teachers/:id` | Update/deactivate a teacher |
| PUT | `/api/teachers/:id/reset-password` | Reset teacher password |

Bulk attendance body:

```json
{"classId":1,"date":"2026-07-27","records":[{"studentId":1,"status":"P","remarks":""}]}
```

Statuses are `P` (present), `A` (absent), `L` (late), and `LV` (leave). A database unique key on `(student_id, date)` prevents duplicates; submissions update an existing record transactionally.

## Security

The API uses Helmet, CORS restricted to `FRONTEND_URL`, request rate limiting, bcrypt cost 12, parameterized mysql2 queries, short-lived JWTs, active-account checks, upload size limits, centralized errors, and role guards. JWT logout is stateless; for immediate server-side revocation, add a refresh-token table or Redis denylist.

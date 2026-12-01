# API compatibility and source inventory

The source exposes 149 HTTP method and path combinations across 31 controllers. This report lists 144 combinations with PHP handlers. Implemented indicates the handler exists. The testing report records which behavior was exercised.

## Contract differences

- PHP shares the source JSON envelope for most routes. Validation errors use that envelope, while ASP.NET Core can return RFC 7807 validation responses or plain text for some file errors.
- The API uses the source JWT HS256 claims and role names. Refresh credentials are SHA-256 digests at rest and access-token verification reads the account's current role. Password creation takes at most 72 UTF-8 bytes to match BCrypt's effective length.
- Blog output strips unsupported tags and tag attributes before returning HTML.
- Bulk uploads require `files[]` in PHP multipart requests. The existing ASP.NET frontend sends repeated `files` fields. Adjust that request before cutover.
- File metadata omits the private disk path. Move compatible imported files into the configured upload directory and verify URLs before switching traffic.
- The realtime WebSocket upgrade uses a separate PHP worker. The REST entry point returns HTTP 400 for a normal request. The Windows laptop module runs in the source host's security context and requires its own service design for hosting. The PHP app never executes the source's arbitrary command action.
- The source database uses PostgreSQL `numeric` and timestamp-with-time-zone types. MySQL stores dates as UTC `DATETIME(6)` and decimals as `DECIMAL(38,12)`. The keyword index uses a 500-character prefix. Some wide PostgreSQL fields map to text storage. Input limits remain in PHP for implemented endpoints.

- Chatbot uses the source routes and stores knowledge, queries, conversation messages, leads, feedback, and analytics. Its PHP answer ranking, generated training questions, intent fallbacks and language handling differ from the original heuristics.
- JSON resume import is transactional. Text PDF import needs a configured Poppler `pdftotext` executable supporting the documented section format. Layout heuristics differ from the source parser.
- Child REST endpoints check ownership, including SOS creation. The PHP WebSocket worker publishes SOS, location and geofence events. Location ingestion is available to trusted in-process callers; the source did not expose an inbound GPS HTTP route.

## Endpoint inventory

### Auth

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/auth/login` | Implemented |
| POST | `/api/auth/register` | Implemented |
| POST | `/api/auth/refresh` | Implemented |
| POST | `/api/auth/logout` | Implemented |
| GET | `/api/auth/me` | Implemented |
| POST | `/api/auth/change-password` | Implemented |

### Blog

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/blog` | Implemented |
| POST | `/api/blog` | Implemented |
| PUT | `/api/blog/{id}` | Implemented |
| DELETE | `/api/blog/{id}` | Implemented |

### Certifications

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/certifications` | Implemented |
| POST | `/api/certifications` | Implemented |
| PUT | `/api/certifications/{id}` | Implemented |
| DELETE | `/api/certifications/{id}` | Implemented |

### Chatbot

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/chatbot/chat` | Implemented |
| POST | `/api/chatbot/ask` | Implemented |
| GET | `/api/chatbot/questions` | Implemented |
| GET | `/api/chatbot/search` | Implemented |
| GET | `/api/chatbot/categories` | Implemented |
| GET | `/api/chatbot/suggested-questions` | Implemented |
| GET | `/api/chatbot/intents` | Implemented |
| GET | `/api/chatbot/conversations/{sessionId}` | Implemented |
| POST | `/api/chatbot/feedback` | Implemented |
| POST | `/api/chatbot/leads` | Implemented |
| GET | `/api/chatbot/admin/knowledge` | Implemented |
| POST | `/api/chatbot/admin/knowledge` | Implemented |
| PUT | `/api/chatbot/admin/knowledge/{id}` | Implemented |
| DELETE | `/api/chatbot/admin/knowledge/{id}` | Implemented |
| POST | `/api/chatbot/admin/knowledge/auto-train` | Implemented |
| POST | `/api/chatbot/admin/knowledge/bulk-import` | Implemented |
| GET | `/api/chatbot/admin/queries` | Implemented |
| POST | `/api/chatbot/admin/queries/{id}/review` | Implemented |
| POST | `/api/chatbot/admin/intents` | Implemented |
| PUT | `/api/chatbot/admin/intents/{id}` | Implemented |
| DELETE | `/api/chatbot/admin/intents/{id}` | Implemented |
| GET | `/api/chatbot/admin/conversations` | Implemented |

### Children

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/children` | Implemented |
| GET | `/api/children/{id}` | Implemented |
| POST | `/api/children/pair-code` | Implemented |
| POST | `/api/children/pair` | Implemented |
| PUT | `/api/children/{id}/name` | Implemented |
| DELETE | `/api/children/{id}` | Implemented |
| PATCH | `/api/children/{id}/tracking` | Implemented |
| GET | `/api/children/{id}/location` | Implemented |
| GET | `/api/children/{id}/location/history` | Implemented |

### Contact

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/contact` | Implemented |
| GET | `/api/contact` | Implemented |
| PUT | `/api/contact/{id}/read` | Implemented |
| DELETE | `/api/contact/{id}` | Implemented |

### Dashboard

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/dashboard` | Implemented |

### Education

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/education` | Implemented |
| POST | `/api/education` | Implemented |
| PUT | `/api/education/{id}` | Implemented |
| DELETE | `/api/education/{id}` | Implemented |

### EmergencyContacts

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/emergency-contacts` | Implemented |
| POST | `/api/emergency-contacts` | Implemented |
| PUT | `/api/emergency-contacts/{id}` | Implemented |
| DELETE | `/api/emergency-contacts/{id}` | Implemented |

### Experience

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/experience` | Implemented |
| POST | `/api/experience` | Implemented |
| PUT | `/api/experience/{id}` | Implemented |
| DELETE | `/api/experience/{id}` | Implemented |

### FileServer

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/files-api/upload` | Implemented |
| POST | `/api/files-api/multiple-upload` | Implemented |
| GET | `/api/files-api` | Implemented |
| GET | `/api/files-api/{id}` | Implemented |
| GET | `/api/files-api/download/{id}` | Implemented |
| DELETE | `/api/files-api/{id}` | Implemented |
| DELETE | `/api/files-api/permanent/{id}` | Implemented |
| GET | `/api/files-api/module/{module}` | Implemented |

### Geofences

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/geofences` | Implemented |
| POST | `/api/geofences` | Implemented |
| PUT | `/api/geofences/{id}` | Implemented |
| PATCH | `/api/geofences/{id}` | Implemented |
| DELETE | `/api/geofences/{id}` | Implemented |

### Guardians

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/guardians` | Implemented |
| POST | `/api/guardians` | Implemented |
| PUT | `/api/guardians/{id}/permissions` | Implemented |
| DELETE | `/api/guardians/{id}` | Implemented |

### Health

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/health` | Implemented |

### HrOutreach

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/hr-outreach/send` | Implemented |
| GET | `/api/hr-outreach/logs` | Implemented |
| GET | `/api/hr-outreach/logs/{id}` | Implemented |
| DELETE | `/api/hr-outreach/logs/{id}` | Implemented |
| GET | `/api/hr-outreach/stats` | Implemented |
| GET | `/api/hr-outreach/templates` | Implemented |

### LaptopMonitor

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/LaptopMonitor/status` | Pending |
| GET | `/api/LaptopMonitor/processes` | Pending |
| POST | `/api/LaptopMonitor/action` | Pending |
| POST | `/api/LaptopMonitor/kill-process/{pid:int}` | Pending |
| GET | `/api/LaptopMonitor/logs` | Pending |

### Notifications

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/notifications` | Implemented |
| POST | `/api/notifications/{id}/read` | Implemented |
| POST | `/api/notifications/read-all` | Implemented |

### OnlineClasses

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/online-classes` | Implemented |
| GET | `/api/online-classes/{id}` | Implemented |
| GET | `/api/online-classes/public/{slug}` | Implemented |
| POST | `/api/online-classes` | Implemented |
| PUT | `/api/online-classes/{id}` | Implemented |
| POST | `/api/online-classes/{id}/duplicate` | Implemented |
| DELETE | `/api/online-classes/{id}` | Implemented |

### Profile

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/profile` | Implemented |
| PUT | `/api/profile` | Implemented |

### Projects

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/projects` | Implemented |
| GET | `/api/projects/{id}` | Implemented |
| POST | `/api/projects` | Implemented |
| PUT | `/api/projects/{id}` | Implemented |
| DELETE | `/api/projects/{id}` | Implemented |

### Razorpay

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/create-order` | Implemented |
| POST | `/api/verify-payment` | Implemented |

### Realtime

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/realtime` | Implemented |

### Registration

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/registration` | Implemented |
| GET | `/api/registration` | Implemented |
| GET | `/api/registration/{id}` | Implemented |
| PUT | `/api/registration/{id}/status` | Implemented |
| DELETE | `/api/registration/{id}` | Implemented |
| GET | `/api/registration/stats` | Implemented |

### Resume

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/resume` | Implemented |
| GET | `/api/resume/info` | Implemented |
| POST | `/api/resume/upload` | Implemented |

### ResumeImport

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| POST | `/api/resume-import` | Implemented |
| GET | `/api/resume-import/template` | Implemented |

### Services

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/services` | Implemented |
| POST | `/api/services` | Implemented |
| PUT | `/api/services/{id}` | Implemented |
| DELETE | `/api/services/{id}` | Implemented |

### SiteSetting

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/site-settings` | Implemented |
| PUT | `/api/site-settings` | Implemented |

### Skills

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/skills` | Implemented |
| POST | `/api/skills` | Implemented |
| PUT | `/api/skills/{id}` | Implemented |
| DELETE | `/api/skills/{id}` | Implemented |

### Sos

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/sos` | Implemented |
| POST | `/api/sos/{childId:int}/trigger` | Implemented |
| PATCH | `/api/sos/{sosId:int}/status` | Implemented |

### Testimonials

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/testimonials` | Implemented |
| POST | `/api/testimonials` | Implemented |
| PUT | `/api/testimonials/{id}` | Implemented |
| DELETE | `/api/testimonials/{id}` | Implemented |

### Vocabulary

| Method | ASP.NET Core path | PHP status |
| --- | --- | --- |
| GET | `/api/vocabulary` | Implemented |
| GET | `/api/vocabulary/suggest` | Implemented |
| GET | `/api/vocabulary/categories` | Implemented |
| GET | `/api/vocabulary/lookup/{word}` | Implemented |
| GET | `/api/vocabulary/{id}` | Implemented |
| POST | `/api/vocabulary` | Implemented |
| PUT | `/api/vocabulary/{id}` | Implemented |
| DELETE | `/api/vocabulary/{id}` | Implemented |
| POST | `/api/vocabulary/bulk` | Implemented |
| POST | `/api/vocabulary/seed` | Implemented |

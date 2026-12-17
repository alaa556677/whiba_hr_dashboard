# Whiba HR — Laravel backend, admin dashboard and mobile API

This file describes a Flutter HR app for employees (`whiba_hr`) and asks for the
Laravel project that serves it:

1. **An admin dashboard** that controls everything the app shows. Only admins
   create employees: there is no self registration.
2. **A REST API for the mobile app**, documented with **Swagger (OpenAPI 3)**.
3. **The same look as the app**: the colors, font and shapes in section 3.

The mobile app has its screens but **no API yet**: every screen shows sample
data. The data model and the endpoints below come from those screens, so every
field listed here is something the app displays or sends. Build all of it.

---

## 1. Stack

| Part | Choice |
|---|---|
| Framework | Laravel 12 (or latest stable), PHP 8.3+ |
| Database | MySQL 8 (migrations must also run on SQLite for tests) |
| Mobile auth | Laravel Sanctum, bearer tokens (`Authorization: Bearer <token>`) |
| Dashboard | Filament v3 (panel at `/admin`), themed to section 3 |
| Roles | `spatie/laravel-permission` |
| Swagger | `darkaonline/l5-swagger` with PHP 8 attributes (`#[OA\...]`) on the API controllers; UI at `/api/documentation`, JSON at `/docs/api-docs.json` |
| PDF | `barryvdh/laravel-dompdf` (or `spatie/laravel-pdf`), Arabic + RTL with the Cairo font |
| QR codes | `simplesoftwareio/simple-qrcode` (or `endroid/qr-code`) |
| Push notifications | Firebase Cloud Messaging (`kreait/laravel-firebase`) |
| Excel export | `maatwebsite/excel` (or Filament's built-in exporter) |
| Activity log | `spatie/laravel-activitylog` |
| Tests | Pest; a feature test for every API endpoint |

Languages: **Arabic (default, RTL) and English**, in both the dashboard and the
API. The API reads `Accept-Language: ar|en` and returns texts in that language.
Content that admins type in (holiday names, policy text, notification texts,
leave type names…) is stored in both languages (`name_ar`, `name_en` or
`spatie/laravel-translatable`).

---

## 2. Who uses what

| User | Where | What they do |
|---|---|---|
| **Employee** | Mobile app only | Checks in and out by QR code, sees pay, leaves and debts, sends requests |
| **Super admin** | Dashboard | Everything, including admin users and roles |
| **HR** | Dashboard | Employees, attendance, leaves, requests, documents, policies, notifications |
| **Finance** | Dashboard | Payroll, payslips, incentives and deductions, advances and installments |
| **Direct manager** | Dashboard, limited | Sees and approves the requests of **their own team only** |

- Employees (`employees` table, Sanctum tokens) and dashboard users (`users`
  table) are separate. A dashboard user can be linked to an employee
  (`users.employee_id`); that is how a manager sees their team
  (`employees.manager_id = users.employee_id`).
- **Employees are created only by an admin** (HR or super admin). On create the
  dashboard generates a temporary password (or lets the admin type one), and can
  send it by SMS or email. The employee must change it at first login
  (`must_change_password`). There is **no** register endpoint.
- Every role and permission is editable in the dashboard (permission per
  resource and action: view, create, update, delete, approve, export).

---

## 3. Design: the same look as the app

The dashboard must look like the app: same colors, same font, same rounded
cards. Configure Filament's theme (custom `theme.css` + `->colors()`), do not
leave Filament's default amber/gray.

### 3.1 Colors (copy exactly)

| Token | Hex | Used for |
|---|---|---|
| `primary` | `#435629` | Brand olive green: primary buttons, active menu item, links, the attendance card, approved/completed chips |
| `primarySoft` | `#E3F1EA` | Background of success/approved chips, soft highlights |
| `warning` | `#B45309` | Warning icons |
| `warningSoft` | `#FDF0DC` | Background of pending chips and warning boxes |
| `warningText` | `#92400E` | Text of pending chips and warnings |
| `warningDark` | `#3D2A0D` | Dark text on warning backgrounds |
| `warningBorder` | `#F2D2C6` | Border of warning boxes |
| `gold` | `#F2B84B` | Accents (bonuses, stars) |
| `danger` | `#B42318` | Rejected, deductions, delete buttons, errors |
| `dangerSoft` | `#F8E3DF` | Background of rejected chips and error boxes |
| `info` | `#2B4C8C` | Info icons and links |
| `infoSoft` | `#E3E9F5` | Info boxes |
| `whatsapp` | `#0F7A40` | WhatsApp/contact buttons |
| `whatsappSoft` | `#E6F4EC` | Their background |
| `appBackground` | `#F5F3EE` | Page background (warm off-white) |
| `cardBackground` | `#FFFFFF` | Cards, tables, modals |
| `textPrimary` | `#1A1A18` | Main text |
| `textSecondary` | `#5F5B53` | Secondary text, labels |
| `textHint` | `#6B7280` | Placeholders, hints |
| `icon` | `#9CA3AF` | Inactive icons |
| `border` | `#E4E0D8` | Card and table borders |
| `inputBorder` | `#D6D1C7` | Form field borders |
| `divider` | `#EFECE6` | Dividers, table row separators |

Status chips (same mapping as the app):

| Status | Text | Background |
|---|---|---|
| pending / under review | `#92400E` | `#FDF0DC` |
| approved / completed / paid | `#435629` | `#E3F1EA` |
| rejected | `#B42318` | `#F8E3DF` |

Filament: generate a full shade palette from `#435629` for `primary`
(`Color::hex('#435629')`), `danger` from `#B42318`, `warning` from `#B45309`,
`info` from `#2B4C8C`, `success` from `#435629`, `gray` from a warm gray close
to `#5F5B53`. Page background `#F5F3EE`, sidebar white with the active item on
`#E3F1EA` and `#435629` text.

### 3.2 Font and shapes

- Font: **Cairo** (weights 400, 500, 600, 700, 800), for Arabic and English, in
  the dashboard and in generated PDFs.
- Arabic is the default locale: the whole dashboard is RTL; English switches to
  LTR. A language switch is in the top bar.
- Large rounded corners: cards 20–28px, buttons 16–22px, chips fully rounded,
  inputs 14px. Thin `#E4E0D8` borders, very light shadows.
- Headline cards use the app's "hero" style: solid `#435629` card with white
  text (as in the app's attendance card and net salary card).
- Font scale of the app, as a reference: captions 12, body 13–14, titles 16–18,
  section headings 20–22, big numbers 26–34, hero clock 44.

### 3.3 Words to use (Arabic labels from the app)

Use the same words as the app so admins and employees speak the same language:

| Key | Arabic | English |
|---|---|---|
| pending | قيد المراجعة | Under review |
| approved | معتمدة | Approved |
| rejected | مرفوضة | Rejected |
| completed | مكتمل | Completed |
| payroll in preparation | قيد الإعداد | In preparation |
| paid | تم الصرف | Paid |
| attendance | الدوام / الحضور | Attendance |
| benefits / earnings | الاستحقاقات | Benefits |
| deductions | الاستقطاعات | Deductions |
| debts / advances | المديونية / السلف | Debts / Advances |
| leaves | الإجازات | Leaves |
| annual / casual / sick / unpaid | سنوية / عارضة / مرضية / بدون أجر | Annual / Casual / Sick / Unpaid |
| permissions | الأذونات | Permissions |
| work missions | المأموريات | Work missions |
| punch corrections | تصحيح البصمة | Punch corrections |
| certificates | الشهادات | Certificates |
| complaints | الشكاوى | Complaints |
| deduction appeals | تظلمات الخصم | Deduction appeals |
| internal regulations | اللائحة الداخلية | Internal regulations |
| penalties policy | سياسة الجزاءات | Penalties policy |
| regular day | منتظم | Regular |
| no record | لا يوجد تسجيل | No record |

---

## 4. Data model

Money is `decimal(12,2)`. Times are stored in UTC; every attendance site has a
time zone and all "day" calculations use it. Every table has timestamps; the
important ones also have soft deletes.

### 4.1 Organization

- **settings** (key/value, edited in a Settings page): company name (ar/en),
  logo, currency (default `EGP`), default time zone (default `Africa/Cairo`),
  pay day of the month (default 1), and the policy numbers in 4.9.
- **departments**: name_ar, name_en, head_employee_id.
- **job_titles**: name_ar, name_en, department_id.
- **shifts**: name, start_time (09:00), end_time (17:00), work_days (JSON, e.g.
  Sunday–Thursday), grace_minutes (0). Many shifts allowed; an employee has one.
- **attendance_sites**: name_ar, name_en, latitude, longitude, radius_meters
  (the app uses 15), timezone, is_active, qr_mode (`rotating` | `static`),
  qr_secret (random, hidden), qr_rotation_seconds (default 30). Employees can be
  limited to some sites (pivot `employee_site`; none = all sites).

### 4.2 Employees

**employees**: employee_code (unique, shown in the app), first_name, last_name,
email (unique, nullable), phone (unique, nullable; at least one of email/phone),
password, must_change_password, avatar, job_title_id, department_id,
manager_id (employee), hire_date, shift_id, status (`active` | `suspended` |
`terminated`), basic_salary, allowances (JSON list or child table: transport,
meal…), payment_method (`bank_transfer` | `cash`), bank_name,
bank_account_last4, national_id, national_id_expires_at, insured_wage,
language (`ar`|`en`), notifications_enabled, fcm_token, last_login_at.

Suspended or terminated employees cannot log in (and their tokens are revoked).

### 4.3 Attendance

**attendance_records** (one per employee per day): employee_id, date (site
local date), shift_id, check_in_at, check_out_at, check_in_site_id,
check_out_site_id, check_in_method / check_out_method (`barcode` | `manual` |
`correction`), check_in_lat/lng/accuracy, check_out_lat/lng/accuracy,
late_minutes, early_leave_minutes, worked_minutes, overtime_minutes,
status (`regular` | `late` | `absent` | `on_leave` | `holiday` | `mission` |
`weekend` | `no_record`), leave_type_id (when on leave), notes, edited_by.

**attendance_scans** (raw log of every scan, accepted or rejected): employee_id,
site_id, code, client_time, server_time, lat, lng, accuracy, is_mocked,
device_info, result (`accepted` | rejection reason). Admins can see it.

A nightly job (`attendance:close-day`) marks absent / no_record days, missing
check-outs, and creates the late deductions and alerts (4.6, 4.9).

### 4.4 Leaves and holidays

- **leave_types**: code (`annual`, `casual`, `sick`, `unpaid`, `emergency`),
  name_ar/en, yearly_days (annual 21, casual from settings), is_paid,
  deducts_from_salary (unpaid), requires_attachment (sick: medical report),
  min_notice_days (annual 3), allows_half_day.
- **leave_balances**: employee_id, leave_type_id, year, total_days, used_days,
  booked_days (approved, still in the future), expires_at. The app shows
  "Used 4 days · Booked 3 days (approved) · 14 days available of 21 · balance
  expires on …".
- **public_holidays**: name_ar/en, date, description_ar/en
  ("not deducted from your balance").

### 4.5 Requests (one inbox for every kind)

One **requests** table, so the app's "Track my requests" and the dashboard
inbox read one place:

`id, employee_id, type, status, title, summary, payload (JSON), attachments,
is_confidential, current_step, decided_by, decided_at, decision_note,
created_at`

- `type`: `leave`, `permission`, `mission`, `correction`, `certificate`,
  `advance`, `early_payment`, `complaint`, `deduction_appeal`.
- `status`: `pending`, `approved`, `rejected`, `completed`, `cancelled`.
- **request_steps**: request_id, step (`manager` | `hr` | `finance`),
  status, user_id, note, decided_at. The steps per type:

| Type | Steps | On final approval |
|---|---|---|
| leave | manager → hr | Fill `attendance_records` with `on_leave` for those days; move days to `booked_days`/`used_days`; unpaid leave adds a deduction |
| permission | manager | Excuse the late/early minutes of that day; count it in the month's permissions |
| mission | manager | Mark those hours/days as `mission` (no late, no absence) |
| correction | manager → hr | Write the punch time into the day (`method = correction`) and recompute the day |
| certificate | hr | HR uploads the PDF (or marks the stamped copy ready); status becomes `completed` |
| advance | manager → finance | Create the loan and its installment schedule |
| early_payment | finance | Mark installments paid / shorten the schedule; deduct from next pay if chosen |
| complaint (grievance or complaint) | hr (manager skipped when `is_confidential`) | Status + reply only |
| deduction_appeal | hr | When accepted, cancel or refund the deduction item in the payslip |

Each type's `payload` (validate it with a Form Request per type):

- **leave**: `leave_type`, `from_date`, `to_date`, `half_day` (bool),
  `substitute_employee_id` (optional), `notes`. Server computes `days` (skips
  weekends and public holidays) and refuses when the balance is short or the
  notice is too short.
- **permission**: `permission_type` (`late_morning` | `early_leave` |
  `during_shift`), `date`, `from_time`, `to_time`, `reason`. Max per month and
  max hours from settings (2 per month, 2 hours each).
- **mission**: `mission_type` (`internal` = hours on the same day | `external`
  = one day or more), `date`, `end_date` (external), `from_time`, `to_time`
  (internal), `client`, `transport` (`company_car` | `public_transport` |
  `private_car`), `purpose`.
- **correction**: `date`, `missing_punch` (`check_in` | `check_out`),
  `actual_time`, `reason` (`forgot` | `camera` | `mission` | `other`), `notes`.
  Refused after the deadline (end of the same month by default, setting).
- **certificate**: `addressed_to` (`bank` | `embassy` | `government` |
  `to_whom_it_may_concern`), `entity_name`, `language` (`ar` | `en`), `copies`
  (1–5), `period` (`current_month` | `last_3_months` | `last_6_months` |
  `last_year`), `show_details` (bool), `delivery` (`pdf` | `stamped`).
- **advance**: `amount` (≤ max from settings), `installments` (allowed values
  from settings, e.g. 3, 6, 10, 12), `reason` (`family` | `medical` |
  `education` | `housing` | `other`), `notes`, `agree` (must be true). The app
  warns when a current advance is still open; the server allows it but shows
  it to the approver.
- **early_payment**: `loan_id`, `mode` (`full` | `partial`), `amount`
  (partial), `method` (`next_pay` | `bank_transfer` | `cash`).
- **complaint**: `kind` (`grievance` | `complaint`), `subject` (grievance only:
  `deduction` | `performance` | `rejected_request` | `administrative`), `title`,
  `details`, `attachment`, `is_confidential`.
- **deduction_appeal**: `payslip_item_id`, `reason` (`mission` | `permission`
  | `qr_problem` | `calculation_error` | `other`), `details`, `attachment`.
  Legal deductions (insurance, tax) cannot be appealed: refuse them.

### 4.6 Payroll

- **payroll_periods**: year, month, pay_date, status (`draft` →
  `in_preparation` → `approved` → `paid`), generated_by, approved_by, paid_at.
- **payslips**: payroll_period_id, employee_id, basic_salary, allowances_total,
  incentives_total, overtime_total, earnings_total, social_insurance,
  income_tax, loan_installment, penalties_total, deductions_total, net,
  payment_method, bank_account_last4, status, pdf_path.
- **payslip_items**: payslip_id, kind (`earning` | `deduction`), category
  (earnings: `salary` | `allowance` | `incentive` | `bonus` | `overtime`;
  deductions: `legal` | `installment` | `penalty` | `unpaid_leave`), code,
  title_ar/en, description_ar/en, amount, quantity, rate (overtime: hours ×
  rate), source_type/source_id (attendance day, loan installment, bonus…),
  approved_by, approved_at, is_appealable, status (`active` | `cancelled`).

**bonuses_and_incentives** (entered by HR/finance before payroll): employee,
type (`incentive` | `bonus`), title, amount, month, approved_by. They appear in
the app only after approval ("Approved by direct manager · date").

Payroll generation (a button on the period, also an artisan command): for every
active employee build the payslip from basic salary, allowances, approved
incentives/bonuses, overtime (minutes × rate from settings), social insurance
(employee % of insured wage, setting), income tax (tax brackets, editable
table), the current loan installment, late penalties and unpaid leave. Finance
can edit or add items while `in_preparation`; `approved` locks it; `paid`
sends the payday notification. Payslip PDF in Arabic and English.

The app's "Expected net pay" on the home screen is the payslip of the current
month in `in_preparation` (or a live estimate if not generated yet).

### 4.7 Advances (loans)

- **loans**: employee_id, request_id, amount, installments_count,
  monthly_installment, start_month, reason, status (`active` | `closed` |
  `cancelled`), paid_amount, remaining_amount.
- **loan_installments**: loan_id, number, month, amount, status (`paid` |
  `current` | `upcoming`), payslip_item_id.

### 4.8 Documents, policies, notifications

- **employee_documents**: employee_id, category (`contract` | `insurance` |
  `certificate` | `personal`), title_ar/en, file, mime, size, issued_at,
  expires_at, uploaded_by_type (`admin` | `employee`). HR uploads contracts,
  insurance and certificates; employees upload their personal ones (national
  ID photo, qualification). Expiring documents create an alert ("Your national
  ID photo expires in January 2027").
- **policy_sections**: tab (`internal` | `penalties`), title_ar/en,
  body_ar/en (rich text), sort. Plus a `policy_version` setting ("Version 3 ·
  Last updated January 2026").
- **penalty_rules**: violation_ar/en (late after allowance, no check-out,
  leaving without permission, absence…), and one action per repetition:
  first, second, third time (`warning` | `quarter_day` | `day` | `two_days` |
  `three_days`), repeat window in months (6). The nightly job uses it to create
  penalty deductions.
- **notifications**: employee_id (null = broadcast), category (`requests` |
  `pay` | `attendance` | `leaves` | `general`), title_ar/en, body_ar/en, data
  (JSON: request_id, payslip_id…), read_at. Sent by push (FCM) too. Created
  automatically on: request decided, attendance recorded, bonus added,
  deduction added, missing check-out, payday, holiday coming, document
  expiring. Admins can also send one to an employee, a department or everyone.

### 4.9 Policy settings (editable, with these defaults from the app)

| Setting | Default |
|---|---|
| Working days | Sunday–Thursday |
| Late allowance per month | 60 minutes, then late penalties apply |
| Permissions per month | 2, max 2 hours each |
| Annual leave | 21 days, request at least 3 days before |
| Punch correction deadline | Last day of the same month |
| QR code max age | 5 minutes |
| Max location error | 100 meters |
| Advance max amount | setting (shown in the app as "[max limit]") |
| Advance installment choices | 3, 6, 10, 12 months |
| Overtime hour rate | setting (or multiplier of hourly wage) |
| Social insurance employee share | setting (%) |
| Income tax brackets | editable table |
| Penalty repeat window | 6 months |

---

## 5. Check-in by QR code (must match the app exactly)

How the app works today:

1. The employee scans a QR code shown at the company entrance.
2. The app reads a **fresh GPS position**. It refuses when: GPS off, permission
   denied, position unavailable, **fake GPS app** detected (`isMocked`),
   accuracy worse than 100 m, or farther than `radius_meters` from every site.
3. The app gets the **real time from the internet**, never the phone clock, in
   the **time zone of the GPS position**.
4. If the code contains a time and it is more than **5 minutes** from now, the
   app refuses it ("This code is old"). The app reads the time from a JSON key
   containing `time`, `date`, `timestamp`, `ts`… (ISO 8601 with `Z`, or a unix
   timestamp).
5. It shows a confirmation screen (early/late compared with the shift start),
   then sends the scan when the employee taps "Confirm attendance".

What the backend must do:

- **Rotating QR (default)**: the dashboard has a full screen "kiosk" page per
  site (`/admin/sites/{id}/qr`, also a public signed URL for a tablet at the
  door) that shows a new QR every `qr_rotation_seconds`. Its content is JSON
  the app already understands:

  ```json
  {"site": "<site uuid>", "time": "2026-12-05T06:52:10Z", "sig": "<hmac>"}
  ```

  `sig` = HMAC-SHA256 of `site|time` with the site's `qr_secret`. The page
  shows the site name, a live clock and the company logo, in the app's colors.
- **Static QR** (printed): same JSON without `time`, plus `"v": <version>`;
  regenerating it invalidates the old one. Downloadable as PNG/PDF.
- **Never trust the phone**. On `POST /attendance/scan` the server:
  1. checks the signature and the site;
  2. for a rotating code, checks the code time is within the max age **of the
     server clock**;
  3. checks the sent position is inside the site radius, accuracy ≤ max, and
     `is_mocked` is false;
  4. checks the employee may use this site;
  5. records the time with the **server clock** (UTC) and computes the day in
     the site's time zone; the phone time is stored only for audit;
  6. first scan of the day = check-in, next = check-out (later scans update the
     check-out; ignore scans within 1 minute of the previous one);
  7. computes late/early/overtime from the shift, logs every scan in
     `attendance_scans`, and returns the record.
- Error codes must match the app's messages (section 6.1): `expired_code`,
  `invalid_code`, `outside_site` (with `distance_meters`), `fake_location`,
  `weak_location`, `site_not_allowed`, `already_checked_out`.

---

## 6. Mobile API (`/api/v1`)

### 6.1 Rules

- JSON only, snake_case keys, `Accept-Language: ar|en`.
- Every response has the envelope the app expects:

  ```json
  {"success": true, "message": "…", "error_code": null, "data": { }}
  ```

  Errors: `success: false`, a translated `message`, a stable `error_code`
  (e.g. `invalid_credentials`, `account_suspended`, `validation_error`,
  `expired_code`, `outside_site`, `insufficient_balance`,
  `deadline_passed`), and for validation `data.errors` = field → messages.
- Lists are paginated: `data.items`, `data.meta` (`current_page`,
  `last_page`, `per_page`, `total`).
- Dates `YYYY-MM-DD`, times `HH:mm`, date-times ISO 8601 with offset. Money as
  numbers with `currency` next to them.
- All routes except auth need `Authorization: Bearer <token>`.
- Rate limit login, OTP and scan.

### 6.2 Endpoints

**Auth** (no register: admins create employees)

| Method | Path | Body / notes |
|---|---|---|
| POST | `/auth/login` | `login` (email or phone), `password`, `device_name`, `fcm_token` → `token`, `employee`, `must_change_password` |
| POST | `/auth/otp/send` | `phone` → sends an SMS code (OTP login) |
| POST | `/auth/otp/verify` | `phone`, `code`, `device_name`, `fcm_token` → `token`, `employee` |
| POST | `/auth/forgot-password` | `login` (email or phone) → sends a code |
| POST | `/auth/forgot-password/verify` | `login`, `code` → `reset_token` |
| POST | `/auth/reset-password` | `reset_token`, `password`, `password_confirmation` (8+ chars, one uppercase, one number) |
| POST | `/auth/change-password` | `current_password`, `password`, `password_confirmation` |
| POST | `/auth/logout` | revokes the current token |

**Me and settings**

| Method | Path | Returns |
|---|---|---|
| GET | `/me` | Name, initials, avatar, employee_code, job title, department, hire_date, direct manager, shift, language, notifications_enabled |
| PATCH | `/me/settings` | `language`, `notifications_enabled`, `fcm_token` |

**Home**

| Method | Path | Returns |
|---|---|---|
| GET | `/home` | `greeting_name`, `job_title`, `department`; `today`: date, shift (start/end), check_in, check_out, worked_minutes; `expected_pay`: month, net, earnings_total, deductions_total, pay_date, currency; `leave_balance`: available_days; `debt`: remaining_amount; `latest_updates`: last 3 notifications; `unread_notifications` |

**Attendance**

| Method | Path | Returns |
|---|---|---|
| GET | `/attendance/sites` | Active sites the employee may use: id, name, latitude, longitude, radius_meters, timezone (replaces the list hard-coded in the app) |
| GET | `/attendance/config` | shift start/end, work days, max_code_age_seconds, max_location_error_meters |
| POST | `/attendance/scan` | `code`, `latitude`, `longitude`, `accuracy`, `is_mocked`, `client_time` → `type` (`check_in`/`check_out`), `recorded_at`, `site`, `shift`, `early_minutes` / `late_minutes`, `method` |
| GET | `/attendance/today` | Today's record and the last record ("check-out yesterday 17:05 · Main entrance gate") |
| GET | `/attendance/month?month=2026-09` | Stats (attendance days, late, leave, overtime hours) and the day log: date, day name, check_in, check_out, status, late_minutes, overtime_minutes, leave type |

**Requests** (one set of endpoints for every type, section 4.5)

| Method | Path | Notes |
|---|---|---|
| GET | `/requests?type=&status=` | "My requests" + "Track my requests": type, title, summary, status, created_at, current step ("With HR", "Awaiting direct manager") |
| GET | `/requests/{id}` | Full details, steps, decision note, files |
| POST | `/requests` | `type` + its payload fields (multipart when there is an attachment) |
| POST | `/requests/{id}/cancel` | Only while pending |
| GET | `/requests/form-data?type=` | What the forms need: leave types with available days, remaining permissions this month ("1 of 2"), correction deadline, advance max and installment choices, current open advance, colleagues for "substitute colleague", direct manager name ("sent to Mr. … for approval"), appealable deductions |

**Leaves**

| Method | Path | Returns |
|---|---|---|
| GET | `/leaves/summary` | Annual: total, used, booked, available, expires_at; casual, sick (as per policy), month permissions used/allowed |
| GET | `/leaves/requests` | Leave and permission requests with status |
| GET | `/holidays/upcoming` | name, date, day name, note |

**Salary**

| Method | Path | Returns |
|---|---|---|
| GET | `/payslips?year=` | Months with net and status (Paid / In preparation) |
| GET | `/payslips/{year}/{month}` | net, status, pay_date, payment_method + last4, earnings_total, deductions_total, breakdown (basic, allowances, incentives & bonuses, overtime, social insurance, income tax, loan installment, late deduction) |
| GET | `/payslips/{year}/{month}/pdf` | Payslip PDF (signed URL or stream) |
| GET | `/benefits?month=&filter=all\|salary\|incentives\|bonuses` | total, year_to_date incentives, sections: salary & allowances (basic, transport, meal…), incentives/bonuses/overtime with "approved by … · date", overtime hours × rate |
| GET | `/deductions?month=` | total; legend: legal, installments, penalties; items with description, appealable flag; late allowance used/total; alerts ("You have 35 minutes of late allowance left", "No check-out on 17 September…") |

**Advances**

| Method | Path | Returns |
|---|---|---|
| GET | `/loans/current` | remaining, total, paid amount and count, monthly installment, remaining installments, last installment month, schedule (number, month, amount, status paid/current/upcoming) |
| GET | `/loans` | All advances, open and closed |

New advances and early payments are sent through `POST /requests`
(`type: advance` / `early_payment`).

**Documents, policy, notifications**

| Method | Path | Notes |
|---|---|---|
| GET | `/documents?category=` | id, category, title, type (PDF/Image), size, date, expires_at, download_url; plus alerts |
| POST | `/documents` | Employee uploads a personal document (multipart) |
| GET | `/documents/{id}/download` | File |
| GET | `/policy` | version, last update, internal sections, penalties table (violation × first/second/third time) and the notes |
| GET | `/notifications?category=` | Grouped by today / this week / older; unread count |
| POST | `/notifications/{id}/read`, `/notifications/read-all` | |

### 6.3 Swagger

- Every API route is documented: summary in English (Arabic in description
  is fine), tags per feature (Auth, Home, Attendance, Requests, Leaves, Salary,
  Advances, Documents, Policy, Notifications), request bodies with examples,
  every response including the error envelope and the error codes.
- One schema per resource (`Employee`, `AttendanceDay`, `Payslip`,
  `PayslipItem`, `Request` + one payload schema per request type, `Loan`,
  `Installment`, `Document`, `Notification`…), reused with `$ref`.
- Bearer security scheme; "Authorize" in the UI must work with a token from
  `/auth/login`.
- `Accept-Language` documented as a header parameter on every route.
- Swagger UI at `/api/documentation`, open in local/staging, protected by the
  admin login in production. Regenerate in CI (`php artisan l5-swagger:generate`)
  and commit `storage/api-docs/api-docs.json` so the mobile developer can
  generate models from it.

---

## 7. Dashboard pages

Arabic RTL by default, the app's colors. Every list has search, filters,
sorting, and Excel export; every change is logged in the activity log.

1. **Dashboard (home)**: today's KPIs as cards (present, late, absent, on leave,
   on mission, not checked out yet); pending requests by type with a link to the
   inbox; current payroll period status and totals; charts: attendance of the
   last 30 days, lateness by department, leave usage; expiring documents;
   employees with open advances.
2. **Employees**: list with photo, code, department, status; create/edit form in
   tabs: personal (name, email, phone, national ID), job (title, department,
   direct manager, hire date, shift, allowed sites), salary (basic, allowances,
   insured wage, payment method, bank), leave balances, documents, advances,
   attendance history, requests. Actions: reset password and send it, suspend /
   reactivate (revokes tokens), log out all devices. Bulk import from Excel.
3. **Departments** and **Job titles**.
4. **Shifts**: times, work days, grace minutes, assign to employees in bulk.
5. **Attendance sites**: map picker for the point and the radius (circle on the
   map), time zone, QR mode; buttons: open the kiosk QR screen, download the
   static QR, regenerate the secret.
6. **Attendance**: daily board (who is in, late, absent) and a log with filters
   (date range, department, employee, status). HR can add or edit a punch (with
   a required note, method `manual`). Raw scan log with rejection reasons and
   the scan position on a map. Monthly attendance sheet export.
7. **Requests inbox**: one page with a tab per type and a count badge; a detail
   view with the payload, attachments, employee balances/attendance next to it,
   steps history, and Approve / Reject with a note. Managers see only their
   team and only their step. Confidential complaints are visible to HR only.
8. **Leaves**: leave types, balances per employee and year (bulk yearly reset
   and carry-over), leave calendar of the team, public holidays.
9. **Payroll**: periods; "Generate" creates the payslips; review table (one row
   per employee with earnings, deductions, net); open a payslip to add/edit
   items; Approve, then Mark as paid (sends the notification); payslip PDFs
   (single and bulk zip); bank transfer sheet export.
10. **Incentives & bonuses**: add per employee or in bulk, approve.
11. **Deductions & penalties**: manual deductions, penalty rules (the
    escalation table), list of automatic late penalties.
12. **Advances**: loans with their schedule, record early payments, close a
    loan.
13. **Documents**: upload per employee (contract, insurance, certificates),
    see personal uploads, expiry alerts.
14. **Company policy**: edit the internal regulations sections and the
    penalties table (ar/en), version number. Shown in the app as is.
15. **Notifications**: send to an employee, a department or everyone (title and
    body ar/en, category); history of sent notifications.
16. **Settings**: company info and logo, currency, time zone, pay day, every
    policy number of 4.9, tax brackets, SMS/FCM keys.
17. **Admin users & roles**: dashboard users, link to an employee, roles and
    permissions.
18. **Activity log**: who changed what and when.

---

## 8. Deliverables and quality

- Migrations, models with relations and casts, factories, and a seeder with
  demo data that matches the app's samples (employee "Ahmed Mahmoud", Senior
  Accountant · Finance Department, manager "Khaled Samir", shift 9:00–17:00,
  the "Main office" site, a September 2026 payslip with net 14,350 EGP, an
  advance of 5,000 EGP over 10 installments, a few requests in every status),
  plus a super admin account printed by the seeder.
- API Resources for every response (no raw models), Form Requests for every
  input, Policies for every model, services/actions for the business rules
  (attendance scan, request approval, payroll generation) with unit tests.
- Queued jobs for notifications and PDFs; scheduled commands:
  `attendance:close-day` (nightly), `documents:expiry-alerts` (daily),
  `holidays:upcoming-alerts` (daily), `leaves:yearly-reset` (yearly).
- Feature tests for every endpoint, including the scan rejections.
- A README with setup, the admin login, the scheduler/queue commands, and the
  Swagger URL.

## 9. Changes the mobile app will need later (for information)

These are not part of this Laravel work, but the API must make them possible:

- Remove the register screen; login by email/phone + password or OTP only.
- Replace the hard-coded site list and shift start with `/attendance/sites`
  and `/attendance/config`.
- Send `latitude`, `longitude`, `accuracy`, `is_mocked` and the phone's
  network time with each scan; show the server's error message on refusal.
- Read the `success / message / error_code / data` envelope everywhere.

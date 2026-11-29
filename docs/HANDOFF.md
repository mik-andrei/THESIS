# Project Handoff — Cloud Attendance Monitoring, RFID & USB SMS System

**Repository:** https://github.com/mik-andrei/THESIS (`main` branch)  
**Live Cloud Website:** https://thesis-attendance-app-fsgxh9fag6a0b9dm.eastasia-01.azurewebsites.net/  
**Live Health / DB Check:** https://thesis-attendance-app-fsgxh9fag6a0b9dm.eastasia-01.azurewebsites.net/api/health.php  

---

## 1. Live Cloud Infrastructure (Azure for Students — $100 Credit)

| Component | Azure Resource / Value | Notes |
|---|---|---|
| **Resource Group** | `rg-thesis-attendance` | Holds both Web App & MySQL server |
| **Web App (Frontend + API)** | `thesis-attendance-app` | Linux, PHP 8.2, **Free `F1` tier ($0/mo)**, East Asia |
| **Public Web URL** | `https://thesis-attendance-app-fsgxh9fag6a0b9dm.eastasia-01.azurewebsites.net/` | Auto-deploys `./web` on every `git push origin main` |
| **Public MySQL Server** | `thesis-attendance-db.mysql.database.azure.com` | Azure Database for MySQL Flexible Server (`8.4.11-azure`), **Burstable `B1ms`** |
| **MySQL Port / TLS** | `3306` / `DB_SSL_MODE=REQUIRED` | Public access enabled + *"Allow public access from any Azure service"* checked |
| **Database Name** | `thesis_attendance` | 13 tables imported from `database/schema.sql` & `database/seed.sql` |
| **MySQL Admin Username** | `thesismikhail` | Set in Azure App Service Environment Variables |

### Private Secrets (Share Over Private Chat Only — NEVER Commit to GitHub)
- **Azure MySQL Password (`DB_PASS`):** *(stored in Azure Portal → `thesis-attendance-app` → Settings → Environment variables)*
- **Hardware API Key (`HARDWARE_API_KEY`):** *(stored in Azure Portal → `thesis-attendance-app` → Settings → Environment variables; must match `hardware/laptop_bridge/.env`)*
- **GitHub Actions Secret:** `AZURE_WEBAPP_PUBLISH_PROFILE` is already configured under **GitHub Repo → Settings → Secrets and variables → Actions**.

> **Budget Tip ($100 Student Credit):** The Web App (`F1`) is **$0/mo**. If you aren't testing for several days, click **Stop** on `thesis-attendance-db` in Azure Portal to pause compute charges to **$0/hr** (just click **Start** 2 minutes before your demo).

---

## 2. Website Login Accounts (RBAC) & Staff Registration Codes

### Pre-Seeded Staff Accounts
| Role | Username | Password | Permissions |
|---|---|---|---|
| **Administrator** | `admin` | `admin123` | Full system access: Dashboard, Gate & Subject RFID, Absence Alerts, Students/RFID CRUD, Parent Contacts CRUD, USB SMS Queue, Staff RBAC Roles, Threshold Settings & Security Audit Log |
| **Teacher / Adviser** | `teacher` | `teacher123` | Dashboard, Subject RFID Scanning, Finalize Subject Absences & Queue Parent SMS, Run 3-Consecutive Absence Checks, View Students/Guardians & SMS Status |
| **Gate Operator** | `gate` | `gate123` | Dedicated Gate RFID Scanner Terminal & Recent Gate Entry Log only |

### Role Registration Codes (for `/register.php`)
- **Admin:** `THESIS-ADMIN-2026`
- **Teacher / Adviser:** `THESIS-TEACHER-2026`
- **Gate Operator:** `THESIS-GATE-2026`

*(Change default passwords and registration codes before final live school deployment via Azure Environment Variables.)*

---

## 3. Repository Structure

```text
THESIS/
├── .github/workflows/
│   └── azure-webapps-php.yml       # Auto-deploys ./web to Azure App Service on push to main
├── database/
│   ├── schema.sql                  # Full MySQL 8.0+ schema (13 tables)
│   ├── seed.sql                    # Seeded RBAC accounts, sample students/RFIDs, parents, subjects
│   └── import_azure.php            # CLI PHP helper to import SQL into Azure MySQL over TLS
├── web/                            # Deployed to Azure App Service
│   ├── index.php                   # RBAC Login
│   ├── register.php                # Role-code protected Staff Registration
│   ├── dashboard.php               # Role-aware Web Portal (Admin, Teacher, Gate)
│   ├── logout.php
│   ├── api/
│   │   ├── scan.php                # POST RFID tap (GATE or SUBJECT) -> Azure MySQL
│   │   ├── evaluate.php            # POST 3-consecutive & missed-subject detector -> Alert + SMS queue
│   │   ├── sms_queue.php           # GET queued SMS / POST Sent or Failed from Laptop USB SMS Bridge
│   │   ├── live.php                # GET 5-second live dashboard & gate feed
│   │   └── health.php              # Cloud & MySQL health check
│   ├── includes/
│   │   ├── config.php              # Reads Azure Environment Variables (no localhost hardcoding)
│   │   ├── db.php                  # Public MySQL PDO connector with TLS support
│   │   ├── auth.php                # Session security, CSRF, RBAC middleware, audit logging
│   │   └── AttendanceService.php   # Core RFID, Subject Absence, Class Cutting, 3-Consecutive & SMS logic
│   └── assets/
│       ├── css/style.css           # Clean institutional stylesheet
│       └── js/app.js               # Live polling, RFID form submit, modals, absence triggers
├── hardware/
│   ├── laptop_bridge/
│   │   ├── bridge.py               # Laptop bridge: USB RFID + Waveshare SIM7600G-H USB SMS AT sender
│   │   ├── requirements.txt        # pyserial, requests, python-dotenv
│   │   └── .env.example            # Template for laptop bridge secrets
│   └── esp32_rfid/
│       └── esp32_rc522_azure.ino   # Optional standalone Wi-Fi ESP32 + RC522 RFID firmware
├── deploy/
│   └── AZURE_STUDENT_GUIDE.md      # Full Azure provisioning guide
├── docs/                           # Thesis manuscript, SRS/HRS PDFs, and this HANDOFF.md
└── legacy/                         # Archived early Tkinter & static HTML/PHP prototypes
```

---

## 4. Hardware Integration Runbook (RFID + USB SMS Module)

### A. Registering a Physical RFID Card (No Flashing Required)
Every RFID card already has a permanent factory **UID** — never write/flash anything onto the card:
1. Plug the USB RFID reader into the laptop (plug-and-play HID keyboard mode).
2. Log into the website as `admin` → **Students & RFID** → **+ Register Student & Guardian**.
3. Click the **RFID Card UID** box and **tap the RFID card** once (it auto-fills the UID).
4. Enter student details + the **parent's real mobile number** (`+639...` or `09...`) → click **Save**.

### B. Scanning Attendance with the RFID Reader
- **Browser Mode (zero scripts needed for RFID):** Open **Gate RFID Scanner** (or **Subject Attendance**), click the scan box, and tap the student's RFID card. It saves directly to Azure MySQL and updates all connected screens within 5 seconds.
- **Unrecognized Cards:** Tapping an unregistered RFID card displays a red alert and logs the UID in `unrecognized_scans`.
- **ESP32 + RC522 Alternative:** If using a wired MFRC522 + ESP32 instead of a USB reader, flash `hardware/esp32_rfid/esp32_rc522_azure.ino` with Wi-Fi credentials, the live Azure URL, and `HARDWARE_API_KEY`.

### C. Running the USB SMS Hardware Bridge (`Waveshare SIM7600G-H`)
Because Azure runs in the cloud and the SMS module is plugged into the laptop via USB, run `bridge.py` on the laptop:
1. Insert a **Nano SIM card with active SMS load/promo** into the Waveshare SIM7600G-H dongle, attach the LTE antenna, and plug it into USB.
2. Open **Windows Device Manager → Ports (COM & LPT)** and note the AT Command port (e.g., `SimTech HS-USB AT Port 9001 (COM4)`).
3. On the laptop:
   ```powershell
   git clone https://github.com/mik-andrei/THESIS.git
   cd THESIS\hardware\laptop_bridge
   pip install -r requirements.txt
   copy .env.example .env
   ```
4. Edit `hardware\laptop_bridge\.env`:
   ```env
   AZURE_BASE_URL=https://thesis-attendance-app-fsgxh9fag6a0b9dm.eastasia-01.azurewebsites.net
   HARDWARE_API_KEY=<same HARDWARE_API_KEY set in Azure Portal>
   SMS_COM_PORT=COM4
   SMS_BAUD_RATE=115200
   DRY_RUN_SMS=false
   ```
5. Start the bridge:
   ```powershell
   python bridge.py --stdin-rfid
   ```
   *(Set `DRY_RUN_SMS=true` first if you want to verify cloud queue pickup without spending SIM load.)*

---

## 5. How to Demo the Absence & Parent SMS Rules

1. **Missed Specific Subject / Class Cutting:**
   - Tap a student's card at **Gate RFID Scanner** (so they are marked present on campus).
   - Go to **Subject Attendance**, select a subject (e.g. `MATH-7A`), do **not** scan that student for the subject, and click **Check Missing Students & Queue Parent SMS**.
   - Result: Student is flagged **`Cutting Class`**, an alert is logged in **Absence Alerts** (and stored in `attendance_alerts`), and an SMS is queued in **USB SMS Queue** (`sms_logs`) to the parent's phone number. Within 4 seconds, `bridge.py` sends the SMS via the USB dongle and updates status to **`Sent`**.
2. **Three (3) Consecutive Absences:**
   - Pre-seeded student **`Carlos Mendoza`** (`20260003`) already has **2 prior consecutive absences**.
   - Go to **Absence Alerts** → click **Run 3-Consecutive Absence Check**.
   - Result: Carlos hits 3 consecutive absences, updates to **`At-Risk`** under **Students & RFID**, logs a **Critical** alert on the website, and queues an urgent SMS to his guardian's phone number for the USB SMS module.

---

## 6. Pushing Future Code Changes
Every time you edit code inside `web/` and push to `main`, GitHub Actions automatically redeploys to Azure (~1 minute):
```powershell
git add -A
git commit -m "Describe your change"
git push origin main
```
Monitor deployments at: https://github.com/mik-andrei/THESIS/actions

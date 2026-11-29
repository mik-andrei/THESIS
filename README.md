# Attendance Monitoring & Pattern Analysis System (Cloud + RFID + USB SMS)

Role-based school attendance monitoring platform deployed on **Azure App Service + Azure Database for MySQL**, integrated with **RFID scanning hardware** and a **USB GSM/LTE SMS hardware module** (`Waveshare SIM7600G-H`) for automated parent notifications.

---

## Repository Structure

```text
THESIS/
├── .github/workflows/
│   └── azure-webapps-php.yml       # Auto-deploys ./web to Azure App Service on push to main
├── database/
│   ├── schema.sql                  # Public MySQL 8.0 schema (RBAC, RFID, Subjects, Alerts, SMS Queue)
│   └── seed.sql                    # Sample accounts, students + RFID UIDs, parent numbers, subjects
├── web/                            # Cloud Web Application & REST API (PHP 8.2 + PDO MySQL TLS)
│   ├── index.php                   # Staff Login (RBAC)
│   ├── register.php                # Staff Registration (role-code protected)
│   ├── dashboard.php               # Role-aware Web Portal (Admin, Teacher, Gate Operator)
│   ├── logout.php
│   ├── api/
│   │   ├── scan.php                # POST RFID tap (Gate or Subject) -> MySQL + live dashboard
│   │   ├── evaluate.php            # POST check: 3-consecutive & missed-subject absences -> Alert + SMS
│   │   ├── sms_queue.php           # GET queued SMS & POST delivery status from USB SMS module
│   │   ├── live.php                # GET real-time dashboard polling endpoint
│   │   └── health.php              # Cloud & MySQL health check
│   ├── includes/
│   │   ├── config.php              # Azure Environment Variable & .env loader (no hardcoded localhost)
│   │   ├── db.php                  # Public MySQL PDO connector with SSL/TLS support
│   │   ├── auth.php                # Session security, CSRF, RBAC guards, Audit logging
│   │   └── AttendanceService.php   # Core RFID, Subject Absence, 3-Consecutive Absence, & SMS engine
│   └── assets/
│       ├── css/style.css           # Clean institutional UI stylesheet
│       └── js/app.js               # Live polling, RFID terminal handler, modals
├── hardware/
│   ├── laptop_bridge/
│   │   ├── bridge.py               # Laptop USB RFID reader + USB SMS Dongle (SIM7600G-H AT commands)
│   │   ├── requirements.txt
│   │   └── .env.example
│   └── esp32_rfid/
│       └── esp32_rc522_azure.ino   # Optional standalone Wi-Fi ESP32 + MFRC522 RFID firmware
├── deploy/
│   └── AZURE_STUDENT_GUIDE.md      # Step-by-step $100 Azure for Students deployment guide
├── docs/                           # Thesis manuscript & SRS/HRS reference PDFs
├── legacy/                         # Archived early desktop & static mockups
└── .env.example                    # Environment variable template
```

---

## How Hardware + Cloud Software Work Together

```text
[Student RFID Card]
       │
       ▼
[USB RFID Reader on Laptop]  ──or──►  [ESP32 + RC522 over Wi-Fi]
       │                                        │
       └──────────────┬─────────────────────────┘
                      │ HTTPS POST /api/scan.php (X-API-Key)
                      ▼
       [Azure App Service (PHP 8.2 Web + API)]
                      │ TLS 1.2+ (Port 3306)
                      ▼
     [Azure Database for MySQL (Public Cloud DB)]
       • Logs Gate & Subject attendance instantly (live on website)
       • Detects Missed Specific Subject / Class Cutting -> logs website alert
       • Detects 3+ Consecutive Absences -> flags At-Risk + logs website alert
       • Looks up parent phone in `guardians` -> queues row in `sms_logs`
                      │
                      │ HTTPS GET/POST /api/sms_queue.php (every 4s)
                      ▼
     [Laptop running hardware/laptop_bridge/bridge.py]
                      │ USB Serial AT Commands (AT+CMGF=1, AT+CMGS)
                      ▼
     [Waveshare SIM7600G-H USB SMS Module] ──► SMS delivered to Parent's Phone
```

---

## Role-Based Access Control (RBAC) — Seeded Demo Accounts

After importing `database/schema.sql` and `database/seed.sql`:

| Role | Username | Password | Capabilities |
|---|---|---|---|
| **Administrator** | `admin` | `admin123` | Full access: Dashboard, Gate & Subject RFID, Absence Alerts, Students/RFID CRUD, Parent Numbers CRUD, USB SMS Queue, Staff RBAC Roles, Threshold Settings & Audit Logs |
| **Teacher / Adviser** | `teacher` | `teacher123` | Dashboard, Subject RFID Scanning, Finalize Subject Absences & Trigger Parent SMS, 3-Consecutive Absence Checks, Student/Guardian Directory, SMS Status |
| **Gate Operator** | `gate` | `gate123` | Dedicated Gate RFID Terminal & Today's Gate Entry Feed |

---

## Quick Start

### 1. Deploy Public MySQL & Web App to Azure ($100 Student Credit)
Follow [deploy/AZURE_STUDENT_GUIDE.md](deploy/AZURE_STUDENT_GUIDE.md) to provision **Azure Database for MySQL Flexible Server (`B1ms`)** + **Azure App Service (`PHP 8.2`)** within your $100 student credit.

### 2. Run the Laptop Hardware Bridge (USB RFID + USB SMS Dongle)
On the laptop where your **USB SMS Module (`SIM7600G-H`)** and/or **USB RFID Reader** are plugged in:

```powershell
cd hardware/laptop_bridge
copy .env.example .env
# Edit .env with your AZURE_BASE_URL, HARDWARE_API_KEY, and SMS_COM_PORT (from Device Manager)
pip install -r requirements.txt

# Run both USB SMS polling + USB HID RFID scanner:
python bridge.py --stdin-rfid
```

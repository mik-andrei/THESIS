#!/usr/bin/env python3
"""
Laptop Hardware Bridge for Cloud Attendance Monitoring System
-------------------------------------------------------------
1. RFID -> Cloud MySQL & Website:
   Reads RFID card UIDs from either a USB HID Keyboard-Wedge RFID reader (--stdin-rfid)
   or a USB Serial RFID reader (RFID_COM_PORT) and immediately POSTs them to
   Azure Web App `/api/scan.php` (with local SQLite offline queue fallback).

2. Absence Alerts -> USB SMS Hardware Module (Waveshare SIM7600G-H / GSM USB Modem):
   Polls `/api/sms_queue.php` for queued parent notifications (3 consecutive absences,
   missed specific subject, class cutting), transmits real SMS via AT commands over
   USB COM port (`AT+CMGF=1`, `AT+CMGS`), and updates delivery status on the website.
"""

import argparse
import os
import sqlite3
import sys
import threading
import time
from pathlib import Path
from typing import Optional, Tuple

import requests
from dotenv import load_dotenv

try:
    import serial
except ImportError:
    serial = None

BASE_DIR = Path(__file__).resolve().parent
load_dotenv(BASE_DIR / ".env")

AZURE_BASE_URL = os.getenv("AZURE_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
HARDWARE_API_KEY = os.getenv("HARDWARE_API_KEY", "thesis-dev-hardware-key-2026")
SCAN_MODE = os.getenv("SCAN_MODE", "GATE").upper()
SUBJECT_ID = os.getenv("SUBJECT_ID", "").strip()
DEVICE_ID = os.getenv("DEVICE_ID", "GATE-LAPTOP-01")

RFID_COM_PORT = os.getenv("RFID_COM_PORT", "").strip()
RFID_BAUD_RATE = int(os.getenv("RFID_BAUD_RATE", "9600"))

SMS_COM_PORT = os.getenv("SMS_COM_PORT", "").strip()
SMS_BAUD_RATE = int(os.getenv("SMS_BAUD_RATE", "115200"))
SMS_POLL_SECONDS = max(2, int(os.getenv("SMS_POLL_SECONDS", "4")))
DRY_RUN_SMS = os.getenv("DRY_RUN_SMS", "false").lower() in ("1", "true", "yes")

OFFLINE_DB = BASE_DIR / "offline_buffer.db"
HEADERS = {
    "X-API-Key": HARDWARE_API_KEY,
    "Content-Type": "application/json",
    "Accept": "application/json",
}


def init_offline_buffer() -> None:
    with sqlite3.connect(OFFLINE_DB) as conn:
        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS pending_scans (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                rfid_uid TEXT NOT NULL,
                scan_mode TEXT NOT NULL,
                subject_id TEXT,
                device_id TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
            """
        )
        conn.commit()


def push_scan_to_cloud(rfid_uid: str) -> None:
    uid = rfid_uid.strip().upper()
    if not uid:
        return

    payload = {
        "rfid_uid": uid,
        "scan_mode": SCAN_MODE,
        "subject_id": int(SUBJECT_ID) if SUBJECT_ID.isdigit() else None,
        "device_id": DEVICE_ID,
    }

    try:
        resp = requests.post(f"{AZURE_BASE_URL}/api/scan.php", json=payload, headers=HEADERS, timeout=8)
        data = resp.json()
        status_tag = "OK" if data.get("ok") else "REJECTED"
        print(f"[RFID -> CLOUD {status_tag}] {data.get('message') or data.get('error')}")
    except Exception as exc:
        print(f"[RFID OFFLINE BUFFER] Cloud unreachable ({exc}); buffering UID {uid} locally.")
        with sqlite3.connect(OFFLINE_DB) as conn:
            conn.execute(
                "INSERT INTO pending_scans (rfid_uid, scan_mode, subject_id, device_id) VALUES (?, ?, ?, ?)",
                (uid, SCAN_MODE, SUBJECT_ID, DEVICE_ID),
            )
            conn.commit()


def flush_offline_scans() -> None:
    with sqlite3.connect(OFFLINE_DB) as conn:
        rows = conn.execute(
            "SELECT id, rfid_uid, scan_mode, subject_id, device_id FROM pending_scans ORDER BY id ASC LIMIT 20"
        ).fetchall()

    for row_id, uid, mode, subj, dev in rows:
        payload = {
            "rfid_uid": uid,
            "scan_mode": mode,
            "subject_id": int(subj) if subj and str(subj).isdigit() else None,
            "device_id": dev,
        }
        try:
            resp = requests.post(f"{AZURE_BASE_URL}/api/scan.php", json=payload, headers=HEADERS, timeout=8)
            if resp.status_code in (200, 422):
                with sqlite3.connect(OFFLINE_DB) as conn:
                    conn.execute("DELETE FROM pending_scans WHERE id = ?", (row_id,))
                    conn.commit()
                print(f"[OFFLINE SYNC] Flushed buffered RFID scan #{row_id} ({uid}).")
        except Exception:
            break


def send_sms_at_command(port_name: str, baud_rate: int, phone: str, message: str) -> Tuple[bool, str]:
    """
    Sends an SMS through a USB GSM/LTE dongle (e.g. Waveshare SIM7600G-H) using standard 3GPP AT commands.
    """
    if DRY_RUN_SMS:
        time.sleep(0.3)
        return True, f"DRY_RUN OK -> {phone}"

    if serial is None:
        return False, "pyserial not installed"

    try:
        with serial.Serial(port_name, baud_rate, timeout=8) as modem:
            def cmd(at_str: str, wait: float = 0.5) -> str:
                modem.reset_input_buffer()
                modem.write((at_str + "\r\n").encode("utf-8"))
                time.sleep(wait)
                return modem.read_all().decode("utf-8", errors="ignore").strip()

            ping = cmd("AT", 0.4)
            if "OK" not in ping:
                return False, f"Modem did not respond OK to AT ({ping!r})"

            cmd("AT+CMGF=1", 0.4)        # Text mode
            cmd('AT+CSCS="GSM"', 0.4)    # Standard GSM charset

            modem.reset_input_buffer()
            modem.write(f'AT+CMGS="{phone}"\r'.encode("utf-8"))
            time.sleep(0.6)
            prompt = modem.read_all().decode("utf-8", errors="ignore")
            if ">" not in prompt:
                return False, f"No '>' prompt from modem ({prompt.strip()!r})"

            # Send message body terminated by Ctrl+Z (ASCII 26)
            clean_msg = message.replace("\r", " ").replace("\n", " ")[:160]
            modem.write(clean_msg.encode("utf-8", errors="replace") + b"\x1a")

            # Wait up to 12s for cellular network submission (+CMGS: <id> OK)
            deadline = time.time() + 12.0
            collected = ""
            while time.time() < deadline:
                chunk = modem.read_all().decode("utf-8", errors="ignore")
                if chunk:
                    collected += chunk
                    if "+CMGS:" in collected or "\nOK" in collected or "OK\r" in collected:
                        summary = " ".join(collected.split())[:120]
                        return True, summary or "AT+CMGS OK"
                    if "ERROR" in collected:
                        return False, " ".join(collected.split())[:120]
                time.sleep(0.3)

            return False, f"Timeout waiting for +CMGS ({collected.strip()[:80]})"
    except Exception as exc:
        return False, f"Serial error on {port_name}: {exc}"


def sms_worker_loop(stop_event: threading.Event) -> None:
    mode_desc = "DRY-RUN" if DRY_RUN_SMS else f"{SMS_COM_PORT} @ {SMS_BAUD_RATE} baud"
    print(f"[USB SMS WORKER] Polling {AZURE_BASE_URL}/api/sms_queue.php every {SMS_POLL_SECONDS}s ({mode_desc})")

    while not stop_event.is_set():
        flush_offline_scans()

        if SMS_COM_PORT or DRY_RUN_SMS:
            try:
                resp = requests.get(
                    f"{AZURE_BASE_URL}/api/sms_queue.php?limit=5",
                    headers=HEADERS,
                    timeout=8,
                )
                if resp.ok:
                    data = resp.json()
                    for job in data.get("messages", []):
                        sms_id = job["id"]
                        phone = job["recipient_phone"]
                        msg = job["message_content"]
                        print(f"[SMS #{sms_id}] Sending ({job['notification_type']}) to {phone} ({job['recipient_name']})...")

                        ok, modem_reply = send_sms_at_command(SMS_COM_PORT, SMS_BAUD_RATE, phone, msg)
                        status_str = "Sent" if ok else "Failed"
                        print(f"[SMS #{sms_id} {status_str.upper()}] {modem_reply}")

                        requests.post(
                            f"{AZURE_BASE_URL}/api/sms_queue.php",
                            json={"sms_id": sms_id, "status": status_str, "modem_response": modem_reply},
                            headers=HEADERS,
                            timeout=8,
                        )
            except Exception as exc:
                print(f"[SMS POLL WARNING] {exc}")

        stop_event.wait(SMS_POLL_SECONDS)


def serial_rfid_worker_loop(stop_event: threading.Event) -> None:
    if not RFID_COM_PORT or serial is None:
        return
    print(f"[SERIAL RFID WORKER] Listening on {RFID_COM_PORT} @ {RFID_BAUD_RATE} baud...")
    while not stop_event.is_set():
        try:
            with serial.Serial(RFID_COM_PORT, RFID_BAUD_RATE, timeout=1) as ser:
                while not stop_event.is_set():
                    line = ser.readline().decode("utf-8", errors="ignore").strip()
                    if line:
                        push_scan_to_cloud(line)
        except Exception as exc:
            print(f"[SERIAL RFID WARNING] {exc} (retrying in 3s)")
            stop_event.wait(3)


def main() -> None:
    parser = argparse.ArgumentParser(description="Laptop USB RFID & USB SMS Hardware Bridge")
    parser.add_argument("--stdin-rfid", action="store_true", help="Read USB HID keyboard-wedge RFID scans from terminal input")
    parser.add_argument("--dry-run-sms", action="store_true", help="Simulate SMS sending without opening a COM port")
    parser.add_argument("--once", action="store_true", help="Process queued SMS & offline scans once and exit")
    args = parser.parse_args()

    global DRY_RUN_SMS
    if args.dry_run_sms:
        DRY_RUN_SMS = True

    init_offline_buffer()
    print(f"=== Attendance Hardware Bridge -> {AZURE_BASE_URL} ===")

    if args.once:
        flush_offline_scans()
        resp = requests.get(f"{AZURE_BASE_URL}/api/sms_queue.php?limit=10", headers=HEADERS, timeout=8)
        data = resp.json()
        for job in data.get("messages", []):
            ok, reply = send_sms_at_command(SMS_COM_PORT, SMS_BAUD_RATE, job["recipient_phone"], job["message_content"])
            requests.post(
                f"{AZURE_BASE_URL}/api/sms_queue.php",
                json={"sms_id": job["id"], "status": "Sent" if ok else "Failed", "modem_response": reply},
                headers=HEADERS,
                timeout=8,
            )
            print(f"Processed SMS #{job['id']} -> {'Sent' if ok else 'Failed'} ({reply})")
        return

    stop_event = threading.Event()
    sms_thread = threading.Thread(target=sms_worker_loop, args=(stop_event,), daemon=True)
    sms_thread.start()

    if RFID_COM_PORT:
        rfid_thread = threading.Thread(target=serial_rfid_worker_loop, args=(stop_event,), daemon=True)
        rfid_thread.start()

    try:
        if args.stdin_rfid:
            print("[USB HID RFID READY] Tap an RFID card (or type UID + Enter, Ctrl+C to quit):")
            for line in sys.stdin:
                uid = line.strip()
                if uid:
                    push_scan_to_cloud(uid)
        else:
            while True:
                time.sleep(1)
    except KeyboardInterrupt:
        print("\nStopping hardware bridge...")
        stop_event.set()


if __name__ == "__main__":
    main()

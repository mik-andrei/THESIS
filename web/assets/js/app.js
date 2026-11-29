/* ==========================================================================
   CLIENT CONTROLLER: Navigation, Modals, Live RFID Scan, Absence & SMS API
   ========================================================================== */

function switchView(viewId) {
    const sections = document.querySelectorAll('.view-section');
    sections.forEach((sec) => sec.classList.remove('active'));

    const target = document.getElementById('view-' + viewId);
    if (target) {
        target.classList.add('active');
    }

    document.querySelectorAll('.nav-btn').forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.view === viewId);
    });

    if (history.replaceState) {
        history.replaceState(null, '', '#' + viewId);
    }

    if (viewId === 'gate') {
        const inp = document.getElementById('gateRfidInput');
        if (inp) inp.focus();
    }
}

function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

async function submitRfidScan(event, mode) {
    event.preventDefault();
    const form = event.target;
    const rfidInput = form.querySelector('input[name="rfid_uid"]');
    const subjectSelect = form.querySelector('select[name="subject_id"]');
    const deviceInput = form.querySelector('input[name="device_id"]');
    const feedbackEl = form.parentElement.querySelector('.scan-feedback');

    const payload = {
        rfid_uid: rfidInput ? rfidInput.value.trim() : '',
        scan_mode: mode,
        subject_id: subjectSelect ? subjectSelect.value : null,
        device_id: deviceInput ? deviceInput.value : (mode === 'GATE' ? 'GATE-WEB' : 'CLASS-WEB')
    };

    if (!payload.rfid_uid) return;

    try {
        const res = await fetch('api/scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (feedbackEl) {
            feedbackEl.style.display = 'block';
            feedbackEl.className = 'scan-feedback ' + (data.ok ? 'alert-success' : 'alert-danger');
            feedbackEl.textContent = data.message || data.error || 'Scan processed.';
        }

        if (rfidInput) {
            rfidInput.value = '';
            rfidInput.focus();
        }
        await pollLiveFeed();
    } catch (err) {
        if (feedbackEl) {
            feedbackEl.style.display = 'block';
            feedbackEl.className = 'scan-feedback alert-danger';
            feedbackEl.textContent = 'Network error submitting RFID scan.';
        }
    }
}

async function triggerEvaluation(mode, subjectSelectId, dateInputId, resultBannerId) {
    const banner = document.getElementById(resultBannerId);
    const subjEl = subjectSelectId ? document.getElementById(subjectSelectId) : null;
    const dateEl = dateInputId ? document.getElementById(dateInputId) : null;

    const payload = {
        mode: mode,
        subject_id: subjEl ? subjEl.value : null,
        date: dateEl ? dateEl.value : new Date().toISOString().slice(0, 10)
    };

    if (banner) {
        banner.style.display = 'block';
        banner.className = 'alert alert-info';
        banner.textContent = 'Evaluating attendance rules and queueing parent SMS notifications...';
    }

    try {
        const res = await fetch('api/evaluate.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!data.ok) {
            throw new Error(data.error || data.message || 'Evaluation error');
        }

        if (banner) {
            banner.className = 'alert alert-success';
            if (mode === 'subject') {
                banner.textContent = `${data.subject} (${data.date}): Marked ${data.absent_marked} absent (${data.cutting_detected} cutting class), logged ${data.alerts_created} new website alert(s), and queued ${data.sms_queued} parent SMS message(s) for USB SMS hardware.`;
            } else {
                const c = data.consecutive || data;
                banner.textContent = `Consecutive Absence Check (${c.date}): ${c.daily_absents} absent today, ${c.consecutive_alerts_new} new ${c.threshold}+ consecutive-absence alert(s) logged, and ${c.sms_queued} parent SMS message(s) queued.`;
            }
        }
        setTimeout(() => window.location.reload(), 1400);
    } catch (err) {
        if (banner) {
            banner.className = 'alert alert-danger';
            banner.textContent = err.message;
        }
    }
}

async function retrySms(smsId) {
    await fetch('api/sms_queue.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'retry', sms_id: smsId })
    });
    window.location.reload();
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}

async function pollLiveFeed() {
    try {
        const res = await fetch('api/live.php', { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.ok) return;

        const clockEl = document.getElementById('liveServerClock');
        if (clockEl && data.server_time) clockEl.textContent = data.server_time;

        const map = {
            statTotalStudents: data.stats.total_students,
            statPresentToday: data.stats.present_today,
            statLateToday: data.stats.late_today,
            statOpenAlerts: data.stats.open_alerts,
            statSmsQueued: data.stats.sms_queued,
            statSmsSent: data.stats.sms_sent,
            statSmsFailed: data.stats.sms_failed
        };
        Object.entries(map).forEach(([id, val]) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        });

        const gateTbody = document.getElementById('liveGateTableBody');
        if (gateTbody && Array.isArray(data.recent_scans) && data.recent_scans.length > 0) {
            gateTbody.innerHTML = data.recent_scans.map((r) => {
                const badgeCls = r.entry_status === 'Late' ? 'badge-warn' : 'badge-success';
                return `<tr>
                    <td><strong>${escapeHtml(r.student_name)}</strong><span class="subtext">${escapeHtml(r.student_number)}</span></td>
                    <td class="mono">${escapeHtml(r.rfid_uid)}</td>
                    <td>${escapeHtml(r.classroom_code)}</td>
                    <td>${escapeHtml(r.attendance_date)} ${escapeHtml(r.time_fmt)}</td>
                    <td><span class="badge ${badgeCls}">${escapeHtml(r.entry_status)}</span></td>
                </tr>`;
            }).join('');
        }
    } catch (_) {
        // Silent retry on next interval
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const hash = window.location.hash.replace('#', '');
    if (hash && document.getElementById('view-' + hash)) {
        switchView(hash);
    }
    setInterval(pollLiveFeed, 5000);
});

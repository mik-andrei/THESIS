import tkinter as tk
from tkinter import ttk


# ============================================================
# COLORS
# ============================================================

BG = "#F4F6F8"
SIDEBAR = "#17212B"
SIDEBAR_HOVER = "#243442"
WHITE = "#FFFFFF"
TEXT = "#202A33"
MUTED = "#6B7785"
BORDER = "#DCE1E6"
PRIMARY = "#1F5F8B"
SUCCESS = "#2E7D5B"
WARNING = "#B7791F"
DANGER = "#B94A48"


# ============================================================
# MAIN APPLICATION
# ============================================================

class AttendanceSystem:

    def __init__(self, root):
        self.root = root

        self.root.title("Standalone Attendance Monitoring System")
        self.root.geometry("1280x720")
        self.root.minsize(1100, 650)
        self.root.configure(bg=BG)

        self.setup_styles()
        self.create_layout()
        self.show_dashboard()

    # --------------------------------------------------------
    # STYLES
    # --------------------------------------------------------

    def setup_styles(self):

        style = ttk.Style()

        try:
            style.theme_use("clam")
        except:
            pass

        style.configure(
            "Treeview",
            background=WHITE,
            foreground=TEXT,
            rowheight=38,
            fieldbackground=WHITE,
            borderwidth=0,
            font=("Segoe UI", 10)
        )

        style.configure(
            "Treeview.Heading",
            background="#EEF1F4",
            foreground=TEXT,
            font=("Segoe UI", 10, "bold"),
            borderwidth=0
        )

        style.map(
            "Treeview",
            background=[("selected", "#DCEAF3")],
            foreground=[("selected", TEXT)]
        )

    # --------------------------------------------------------
    # LAYOUT
    # --------------------------------------------------------

    def create_layout(self):

        # Sidebar
        self.sidebar = tk.Frame(
            self.root,
            bg=SIDEBAR,
            width=240
        )
        self.sidebar.pack(side="left", fill="y")
        self.sidebar.pack_propagate(False)

        # Main content
        self.main = tk.Frame(
            self.root,
            bg=BG
        )
        self.main.pack(side="right", fill="both", expand=True)

        self.create_sidebar()

    # --------------------------------------------------------
    # SIDEBAR
    # --------------------------------------------------------

    def create_sidebar(self):

        # System title
        title_frame = tk.Frame(
            self.sidebar,
            bg=SIDEBAR
        )
        title_frame.pack(fill="x", pady=(28, 25), padx=22)

        tk.Label(
            title_frame,
            text="ATTENDANCE",
            bg=SIDEBAR,
            fg=WHITE,
            font=("Segoe UI", 16, "bold")
        ).pack(anchor="w")

        tk.Label(
            title_frame,
            text="Monitoring System",
            bg=SIDEBAR,
            fg="#AEB9C4",
            font=("Segoe UI", 10)
        ).pack(anchor="w", pady=(2, 0))

        # Navigation label
        tk.Label(
            self.sidebar,
            text="MAIN MENU",
            bg=SIDEBAR,
            fg="#71808E",
            font=("Segoe UI", 8, "bold")
        ).pack(anchor="w", padx=22, pady=(5, 10))

        self.nav_button("Dashboard", self.show_dashboard)
        self.nav_button("Gate Scanning", self.show_gate_scanning)
        self.nav_button("Classroom Verification", self.show_classroom)
        self.nav_button("Attendance Records", self.show_attendance)
        self.nav_button("Students", self.show_students)
        self.nav_button("SMS Notifications", self.show_sms)
        self.nav_button("Attendance Analysis", self.show_analysis)

        # Bottom section
        bottom = tk.Frame(
            self.sidebar,
            bg=SIDEBAR
        )
        bottom.pack(side="bottom", fill="x", pady=20)

        tk.Label(
            bottom,
            text="SYSTEM ADMINISTRATOR",
            bg=SIDEBAR,
            fg="#71808E",
            font=("Segoe UI", 8, "bold")
        ).pack(anchor="w", padx=22)

        tk.Label(
            bottom,
            text="Administrator",
            bg=SIDEBAR,
            fg=WHITE,
            font=("Segoe UI", 10)
        ).pack(anchor="w", padx=22, pady=(3, 0))

    def nav_button(self, text, command):

        button = tk.Button(
            self.sidebar,
            text=text,
            command=command,
            bg=SIDEBAR,
            fg="#D6DEE5",
            activebackground=SIDEBAR_HOVER,
            activeforeground=WHITE,
            relief="flat",
            borderwidth=0,
            anchor="w",
            padx=22,
            pady=11,
            font=("Segoe UI", 10),
            cursor="hand2"
        )

        button.pack(fill="x")

        button.bind(
            "<Enter>",
            lambda e: button.configure(bg=SIDEBAR_HOVER)
        )

        button.bind(
            "<Leave>",
            lambda e: button.configure(bg=SIDEBAR)
        )

    # --------------------------------------------------------
    # PAGE HEADER
    # --------------------------------------------------------

    def page_header(self, title, subtitle):

        header = tk.Frame(
            self.main,
            bg=BG
        )
        header.pack(fill="x", padx=35, pady=(28, 20))

        tk.Label(
            header,
            text=title,
            bg=BG,
            fg=TEXT,
            font=("Segoe UI", 22, "bold")
        ).pack(anchor="w")

        tk.Label(
            header,
            text=subtitle,
            bg=BG,
            fg=MUTED,
            font=("Segoe UI", 10)
        ).pack(anchor="w", pady=(4, 0))

    # --------------------------------------------------------
    # CLEAR PAGE
    # --------------------------------------------------------

    def clear_page(self):

        for widget in self.main.winfo_children():
            widget.destroy()

    # ========================================================
    # DASHBOARD
    # ========================================================

    def show_dashboard(self):

        self.clear_page()

        self.page_header(
            "Dashboard",
            "Overview of today's attendance activity"
        )

        # Statistics
        stats = tk.Frame(
            self.main,
            bg=BG
        )
        stats.pack(fill="x", padx=35)

        self.stat_card(
            stats,
            "TOTAL STUDENTS",
            "6",
            "Registered students",
            PRIMARY
        )

        self.stat_card(
            stats,
            "PRESENT TODAY",
            "6",
            "Successfully verified",
            SUCCESS
        )

        self.stat_card(
            stats,
            "PENDING VERIFICATION",
            "0",
            "Awaiting classroom scan",
            WARNING
        )

        self.stat_card(
            stats,
            "LATE ARRIVALS",
            "4",
            "Students with tardy minutes",
            DANGER
        )

        # Recent activity
        activity_frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        activity_frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=25
        )

        tk.Label(
            activity_frame,
            text="Recent Attendance Activity",
            bg=WHITE,
            fg=TEXT,
            font=("Segoe UI", 13, "bold")
        ).pack(anchor="w", padx=20, pady=(18, 3))

        tk.Label(
            activity_frame,
            text="Latest gate and classroom verification records",
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 9)
        ).pack(anchor="w", padx=20, pady=(0, 15))

        columns = (
            "student",
            "gate",
            "gate_time",
            "classroom",
            "status"
        )

        tree = ttk.Treeview(
            activity_frame,
            columns=columns,
            show="headings"
        )

        tree.heading("student", text="Student")
        tree.heading("gate", text="Gate")
        tree.heading("gate_time", text="Gate Time")
        tree.heading("classroom", text="Classroom")
        tree.heading("status", text="Status")

        tree.column("student", width=220)
        tree.column("gate", width=150)
        tree.column("gate_time", width=130)
        tree.column("classroom", width=150)
        tree.column("status", width=130)

        records = [
            ("Juan Dela Cruz", "Main Entrance", "07:15 AM", "G7-A", "Verified"),
            ("Maria Santos", "Main Entrance", "07:22 AM", "G7-A", "Verified"),
            ("John Reyes", "Main Entrance", "07:31 AM", "G7-B", "Verified"),
            ("Angela Garcia", "Main Entrance", "07:45 AM", "G8-A", "Verified"),
            ("Daniel Cruz", "Main Entrance", "07:52 AM", "G8-B", "Verified"),
            ("Sofia Mendoza", "Main Entrance", "08:05 AM", "G9-A", "Verified")
        ]

        for record in records:
            tree.insert("", "end", values=record)

        tree.pack(fill="both", expand=True, padx=20, pady=(0, 20))

    def stat_card(self, parent, title, value, subtitle, accent):

        card = tk.Frame(
            parent,
            bg=WHITE,
            width=210,
            height=115,
            highlightbackground=BORDER,
            highlightthickness=1
        )

        card.pack(
            side="left",
            fill="both",
            expand=True,
            padx=(0, 12)
        )

        card.pack_propagate(False)

        tk.Frame(
            card,
            bg=accent,
            width=4
        ).pack(side="left", fill="y")

        content = tk.Frame(
            card,
            bg=WHITE
        )
        content.pack(
            side="left",
            fill="both",
            expand=True,
            padx=15,
            pady=12
        )

        tk.Label(
            content,
            text=title,
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 8, "bold")
        ).pack(anchor="w")

        tk.Label(
            content,
            text=value,
            bg=WHITE,
            fg=TEXT,
            font=("Segoe UI", 23, "bold")
        ).pack(anchor="w", pady=(3, 0))

        tk.Label(
            content,
            text=subtitle,
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 8)
        ).pack(anchor="w")

    # ========================================================
    # GATE SCANNING
    # ========================================================

    def show_gate_scanning(self):

        self.clear_page()

        self.page_header(
            "Gate Scanning",
            "Record student entry at the main entrance"
        )

        container = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        container.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=5
        )

        tk.Label(
            container,
            text="MAIN ENTRANCE",
            bg=WHITE,
            fg=TEXT,
            font=("Segoe UI", 16, "bold")
        ).pack(pady=(40, 5))

        tk.Label(
            container,
            text="Scan student barcode",
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 10)
        ).pack()

        scan_box = tk.Entry(
            container,
            font=("Segoe UI", 16),
            justify="center",
            width=30,
            relief="solid",
            bd=1
        )
        scan_box.pack(pady=25, ipady=10)

        scan_box.insert(0, "Scan barcode here")
        scan_box.bind(
            "<FocusIn>",
            lambda e: scan_box.delete(0, "end")
        )

        tk.Button(
            container,
            text="SCAN STUDENT",
            bg=PRIMARY,
            fg=WHITE,
            activebackground="#174A6B",
            relief="flat",
            font=("Segoe UI", 10, "bold"),
            padx=30,
            pady=12
        ).pack()

        result = tk.Frame(
            container,
            bg="#F1F7F4",
            highlightbackground="#CFE2D8",
            highlightthickness=1
        )
        result.pack(
            pady=35,
            padx=150,
            fill="x"
        )

        tk.Label(
            result,
            text="Last Scan",
            bg="#F1F7F4",
            fg=MUTED,
            font=("Segoe UI", 9)
        ).pack(pady=(15, 2))

        tk.Label(
            result,
            text="Juan Dela Cruz",
            bg="#F1F7F4",
            fg=TEXT,
            font=("Segoe UI", 15, "bold")
        ).pack()

        tk.Label(
            result,
            text="20260001  •  Entry recorded successfully",
            bg="#F1F7F4",
            fg=SUCCESS,
            font=("Segoe UI", 9)
        ).pack(pady=(3, 15))

    # ========================================================
    # CLASSROOM
    # ========================================================

    def show_classroom(self):

        self.clear_page()

        self.page_header(
            "Classroom Verification",
            "Verify student attendance inside the assigned classroom"
        )

        top = tk.Frame(self.main, bg=BG)
        top.pack(fill="x", padx=35)

        tk.Label(
            top,
            text="CLASSROOM",
            bg=BG,
            fg=MUTED,
            font=("Segoe UI", 9, "bold")
        ).pack(side="left")

        classroom = ttk.Combobox(
            top,
            values=["G7-A", "G7-B", "G8-A", "G8-B", "G9-A"],
            state="readonly",
            width=15
        )
        classroom.set("G7-A")
        classroom.pack(side="left", padx=10)

        table_frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        table_frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=20
        )

        columns = (
            "number",
            "name",
            "gate",
            "verification",
            "time"
        )

        tree = ttk.Treeview(
            table_frame,
            columns=columns,
            show="headings"
        )

        headings = {
            "number": "Student Number",
            "name": "Student Name",
            "gate": "Gate Status",
            "verification": "Verification",
            "time": "Classroom Time"
        }

        for col, heading in headings.items():
            tree.heading(col, text=heading)

        tree.column("number", width=160)
        tree.column("name", width=250)
        tree.column("gate", width=150)
        tree.column("verification", width=160)
        tree.column("time", width=150)

        records = [
            ("20260001", "Juan Dela Cruz", "Recorded", "Verified", "07:35 AM"),
            ("20260002", "Maria Santos", "Recorded", "Verified", "07:40 AM"),
            ("20260003", "John Reyes", "Recorded", "Verified", "07:50 AM")
        ]

        for record in records:
            tree.insert("", "end", values=record)

        tree.pack(
            fill="both",
            expand=True,
            padx=20,
            pady=20
        )

    # ========================================================
    # ATTENDANCE
    # ========================================================

    def show_attendance(self):

        self.clear_page()

        self.page_header(
            "Attendance Records",
            "Daily attendance and verification records"
        )

        frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=5
        )

        columns = (
            "id",
            "student",
            "date",
            "gate",
            "classroom",
            "tardy",
            "status"
        )

        tree = ttk.Treeview(
            frame,
            columns=columns,
            show="headings"
        )

        headings = {
            "id": "ID",
            "student": "Student",
            "date": "Date",
            "gate": "Gate Time",
            "classroom": "Classroom Time",
            "tardy": "Tardy",
            "status": "Status"
        }

        for col, heading in headings.items():
            tree.heading(col, text=heading)

        for col in columns:
            tree.column(col, width=130)

        records = [
            (1, "Juan Dela Cruz", "09/16/2026", "07:15", "07:35", "0 min", "Verified"),
            (2, "Maria Santos", "09/16/2026", "07:22", "07:40", "0 min", "Verified"),
            (3, "John Reyes", "09/16/2026", "07:31", "07:50", "1 min", "Verified"),
            (4, "Angela Garcia", "09/16/2026", "07:45", "08:00", "15 min", "Verified"),
            (5, "Daniel Cruz", "09/16/2026", "07:52", "08:10", "22 min", "Verified"),
            (6, "Sofia Mendoza", "09/16/2026", "08:05", "08:20", "35 min", "Verified")
        ]

        for record in records:
            tree.insert("", "end", values=record)

        tree.pack(
            fill="both",
            expand=True,
            padx=20,
            pady=20
        )

    # ========================================================
    # STUDENTS
    # ========================================================

    def show_students(self):

        self.clear_page()

        self.page_header(
            "Student Records",
            "Manage registered students and classroom assignments"
        )

        toolbar = tk.Frame(self.main, bg=BG)
        toolbar.pack(fill="x", padx=35)

        tk.Entry(
            toolbar,
            width=35,
            font=("Segoe UI", 10)
        ).pack(side="left", ipady=7)

        tk.Button(
            toolbar,
            text="Search",
            bg=PRIMARY,
            fg=WHITE,
            relief="flat",
            padx=20,
            pady=8
        ).pack(side="left", padx=8)

        tk.Button(
            toolbar,
            text="+ Add Student",
            bg=SUCCESS,
            fg=WHITE,
            relief="flat",
            padx=20,
            pady=8
        ).pack(side="right")

        frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=20
        )

        columns = (
            "number",
            "name",
            "grade",
            "section",
            "classroom",
            "status"
        )

        tree = ttk.Treeview(
            frame,
            columns=columns,
            show="headings"
        )

        headings = {
            "number": "Student Number",
            "name": "Student Name",
            "grade": "Grade",
            "section": "Section",
            "classroom": "Classroom",
            "status": "Status"
        }

        for col, heading in headings.items():
            tree.heading(col, text=heading)

        records = [
            ("20260001", "Juan Dela Cruz", "7", "A", "G7-A", "Active"),
            ("20260002", "Maria Santos", "7", "A", "G7-A", "Active"),
            ("20260003", "John Reyes", "7", "B", "G7-B", "Active"),
            ("20260004", "Angela Garcia", "8", "A", "G8-A", "Active"),
            ("20260005", "Daniel Cruz", "8", "B", "G8-B", "Active"),
            ("20260006", "Sofia Mendoza", "9", "A", "G9-A", "Active")
        ]

        for record in records:
            tree.insert("", "end", values=record)

        tree.pack(
            fill="both",
            expand=True,
            padx=20,
            pady=20
        )

    # ========================================================
    # SMS
    # ========================================================

    def show_sms(self):

        self.clear_page()

        self.page_header(
            "SMS Notifications",
            "Monitor attendance-related messages sent to guardians"
        )

        frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=5
        )

        tk.Label(
            frame,
            text="Notification Logs",
            bg=WHITE,
            fg=TEXT,
            font=("Segoe UI", 13, "bold")
        ).pack(anchor="w", padx=20, pady=(20, 15))

        tk.Label(
            frame,
            text="No SMS records available.",
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 10)
        ).pack(anchor="center", expand=True)

    # ========================================================
    # ANALYSIS
    # ========================================================

    def show_analysis(self):

        self.clear_page()

        self.page_header(
            "Attendance Analysis",
            "Attendance trends and student attendance performance"
        )

        cards = tk.Frame(self.main, bg=BG)
        cards.pack(fill="x", padx=35)

        self.stat_card(
            cards,
            "ATTENDANCE RATE",
            "100%",
            "Current sample period",
            SUCCESS
        )

        self.stat_card(
            cards,
            "PRESENT",
            "6",
            "Students present",
            PRIMARY
        )

        self.stat_card(
            cards,
            "ABSENT",
            "0",
            "Students absent",
            DANGER
        )

        frame = tk.Frame(
            self.main,
            bg=WHITE,
            highlightbackground=BORDER,
            highlightthickness=1
        )
        frame.pack(
            fill="both",
            expand=True,
            padx=35,
            pady=25
        )

        tk.Label(
            frame,
            text="Attendance Summary",
            bg=WHITE,
            fg=TEXT,
            font=("Segoe UI", 13, "bold")
        ).pack(anchor="w", padx=20, pady=20)

        tk.Label(
            frame,
            text="Analysis results will be generated from recorded attendance data.",
            bg=WHITE,
            fg=MUTED,
            font=("Segoe UI", 10)
        ).pack(anchor="w", padx=20)


# ============================================================
# RUN APPLICATION
# ============================================================

if __name__ == "__main__":

    root = tk.Tk()

    app = AttendanceSystem(root)

    root.mainloop()
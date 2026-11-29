<?php

session_start();

if (!isset($_SESSION["admin_logged_in"]) ||
    $_SESSION["admin_logged_in"] !== true) {

    header("Location: index.php");

    exit;
}

$adminUsername = $_SESSION["admin_username"] ?? "Administrator";

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        DLSU-D Attendance Monitoring System
    </title>

    <link rel="stylesheet" href="style.css">

</head>


<body>


<div class="app">


<!-- =====================================================
     SIDEBAR
===================================================== -->

<aside class="sidebar">


    <div class="brand">

        <div class="school-mark">
            DLSUD
        </div>

        <div>

            <div class="brand-title">
                Attendance
            </div>

            <div class="brand-subtitle">
                Monitoring System
            </div>

        </div>

    </div>



    <div class="menu-title">
        MAIN
    </div>


    <button
        class="nav-item active"
        onclick="showPage('dashboard', this)">

        <span>▦</span>

        Dashboard

    </button>


    <button
        class="nav-item"
        onclick="showPage('gate', this)">

        <span>▣</span>

        Gate Monitoring

    </button>


    <button
        class="nav-item"
        onclick="showPage('classrooms', this)">

        <span>▤</span>

        Classrooms

    </button>


    <button
        class="nav-item"
        onclick="showPage('attendance', this)">

        <span>☷</span>

        Attendance Records

    </button>



    <div class="menu-title">

        MANAGEMENT

    </div>


    <button
        class="nav-item"
        onclick="showPage('students', this)">

        <span>♙</span>

        Students

    </button>


    <button
        class="nav-item"
        onclick="showPage('guardians', this)">

        <span>♧</span>

        Guardians

    </button>


    <button
        class="nav-item"
        onclick="showPage('sms', this)">

        <span>✉</span>

        SMS Notifications

    </button>



    <div class="menu-title">

        REPORTS

    </div>


    <button
        class="nav-item"
        onclick="showPage('analytics', this)">

        <span>◫</span>

        Attendance Analytics

    </button>


    <button
        class="nav-item"
        onclick="showPage('activity', this)">

        <span>≡</span>

        Activity Log

    </button>



    <div class="sidebar-bottom">


        <div class="system-status">

            <span class="status-dot"></span>

            <div>

                <strong>
                    System Online
                </strong>

                <small>
                    Monitoring active
                </small>

            </div>

        </div>



        <div class="administrator">


            <div class="admin-avatar">

                <?php
                echo strtoupper(substr($adminUsername, 0, 1));
                ?>

            </div>


            <div>

                <strong>
                    <?php
                    echo htmlspecialchars($adminUsername);
                    ?>
                </strong>

                <small>
                    Administrator
                </small>

            </div>


        </div>


        <a
            href="logout.php"
            class="logout-button">

            ⇥
            Sign Out

        </a>


    </div>

</aside>



<!-- =====================================================
     MAIN
===================================================== -->

<main class="main-content">


    <!-- TOP BAR -->

    <header class="topbar">


        <div class="breadcrumb">

            DLSU-D

            <span>/</span>

            Attendance Management System

        </div>


        <div class="topbar-right">


            <div class="system-indicator">

                <span></span>

                System Online

            </div>


            <button
                class="profile-button"
                onclick="showPage('profile', null)">

                <div class="mini-avatar">

                    <?php
                    echo strtoupper(substr($adminUsername, 0, 1));
                    ?>

                </div>

                <span>
                    <?php
                    echo htmlspecialchars($adminUsername);
                    ?>
                </span>

                <b>⌄</b>

            </button>


        </div>

    </header>



<!-- =====================================================
     DASHBOARD
===================================================== -->

<section
    id="dashboard"
    class="page active-page">


    <div class="page-header">


        <div>

            <div class="page-label">
                ADMINISTRATOR
            </div>

            <h1>
                Dashboard
            </h1>

            <p>
                Attendance monitoring overview and system status.
            </p>

        </div>


        <button
            class="outline-button"
            onclick="location.reload()">

            ⟳ Refresh

        </button>


    </div>



    <!-- STATISTICS -->

    <div class="stat-grid">


        <div class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    REGISTERED STUDENTS
                </span>

                <div class="stat-icon">
                    ♙
                </div>

            </div>

            <div class="stat-number">
                6
            </div>

            <div class="stat-description">
                Active student accounts
            </div>

        </div>



        <div class="stat-card present">

            <div class="stat-top">

                <span class="stat-label">
                    PRESENT TODAY
                </span>

                <div class="stat-icon">
                    ✓
                </div>

            </div>

            <div class="stat-number">
                6
            </div>

            <div class="stat-description">
                Students verified
            </div>

        </div>



        <div class="stat-card pending">

            <div class="stat-top">

                <span class="stat-label">
                    UNVERIFIED
                </span>

                <div class="stat-icon">
                    !
                </div>

            </div>

            <div class="stat-number">
                0
            </div>

            <div class="stat-description">
                Awaiting classroom verification
            </div>

        </div>



        <div class="stat-card late">

            <div class="stat-top">

                <span class="stat-label">
                    LATE ARRIVALS
                </span>

                <div class="stat-icon">
                    ◷
                </div>

            </div>

            <div class="stat-number">
                4
            </div>

            <div class="stat-description">
                Recorded today
            </div>

        </div>

    </div>



    <!-- QUICK ACTIONS -->

    <div class="section-heading">

        <h2>
            Quick Actions
        </h2>

        <p>
            Frequently used administrative functions.
        </p>

    </div>


    <div class="quick-actions">


        <button
            class="quick-action"
            onclick="showPage('students', null)">

            <div class="quick-icon green">
                +
            </div>

            <div>

                <strong>
                    Register Student
                </strong>

                <span>
                    Add a new student
                </span>

            </div>

            <b>›</b>

        </button>



        <button
            class="quick-action"
            onclick="showPage('attendance', null)">

            <div class="quick-icon blue">
                ☷
            </div>

            <div>

                <strong>
                    Attendance Records
                </strong>

                <span>
                    Review attendance
                </span>

            </div>

            <b>›</b>

        </button>



        <button
            class="quick-action"
            onclick="showPage('analytics', null)">

            <div class="quick-icon gold">
                ◫
            </div>

            <div>

                <strong>
                    Generate Report
                </strong>

                <span>
                    View attendance statistics
                </span>

            </div>

            <b>›</b>

        </button>

    </div>



    <!-- DASHBOARD CONTENT -->

    <div class="dashboard-grid">


        <!-- RECENT ATTENDANCE -->

        <div class="content-card large-card">


            <div class="card-header">

                <div>

                    <h2>
                        Recent Attendance
                    </h2>

                    <p>
                        Latest student verification activity
                    </p>

                </div>


                <button
                    class="text-button"
                    onclick="showPage('attendance', null)">

                    View All

                </button>

            </div>



            <div class="table-container">


                <table>


                    <thead>

                    <tr>

                        <th>
                            STUDENT
                        </th>

                        <th>
                            GATE
                        </th>

                        <th>
                            CLASSROOM
                        </th>

                        <th>
                            TIME
                        </th>

                        <th>
                            STATUS
                        </th>

                    </tr>

                    </thead>


                    <tbody>


                    <tr>

                        <td>

                            <strong>
                                Juan Dela Cruz
                            </strong>

                            <small>
                                20260001
                            </small>

                        </td>

                        <td>
                            Main Entrance
                        </td>

                        <td>
                            G7-A
                        </td>

                        <td>
                            07:35 AM
                        </td>

                        <td>

                            <span class="status verified">
                                Verified
                            </span>

                        </td>

                    </tr>


                    <tr>

                        <td>

                            <strong>
                                Maria Santos
                            </strong>

                            <small>
                                20260002
                            </small>

                        </td>

                        <td>
                            Main Entrance
                        </td>

                        <td>
                            G7-A
                        </td>

                        <td>
                            07:40 AM
                        </td>

                        <td>

                            <span class="status verified">
                                Verified
                            </span>

                        </td>

                    </tr>


                    <tr>

                        <td>

                            <strong>
                                John Reyes
                            </strong>

                            <small>
                                20260003
                            </small>

                        </td>

                        <td>
                            Main Entrance
                        </td>

                        <td>
                            G7-B
                        </td>

                        <td>
                            07:50 AM
                        </td>

                        <td>

                            <span class="status verified">
                                Verified
                            </span>

                        </td>

                    </tr>


                    <tr>

                        <td>

                            <strong>
                                Angela Garcia
                            </strong>

                            <small>
                                20260004
                            </small>

                        </td>

                        <td>
                            Main Entrance
                        </td>

                        <td>
                            G8-A
                        </td>

                        <td>
                            08:00 AM
                        </td>

                        <td>

                            <span class="status verified">
                                Verified
                            </span>

                        </td>

                    </tr>


                    </tbody>

                </table>

            </div>

        </div>



        <!-- SYSTEM STATUS -->

        <div class="content-card">


            <div class="card-header">

                <div>

                    <h2>
                        System Status
                    </h2>

                    <p>
                        Connected monitoring devices
                    </p>

                </div>

            </div>


            <div class="device-list">


                <div class="device">

                    <div class="device-icon">
                        G
                    </div>

                    <div>

                        <strong>
                            Main Entrance
                        </strong>

                        <small>
                            GATE-001
                        </small>

                    </div>

                    <span class="online">
                        Online
                    </span>

                </div>


                <div class="device">

                    <div class="device-icon">
                        G7
                    </div>

                    <div>

                        <strong>
                            G7-A
                        </strong>

                        <small>
                            TABLET-001
                        </small>

                    </div>

                    <span class="online">
                        Online
                    </span>

                </div>


                <div class="device">

                    <div class="device-icon">
                        G8
                    </div>

                    <div>

                        <strong>
                            G8-A
                        </strong>

                        <small>
                            TABLET-002
                        </small>

                    </div>

                    <span class="online">
                        Online
                    </span>

                </div>


                <div class="device">

                    <div class="device-icon">
                        G9
                    </div>

                    <div>

                        <strong>
                            G9-A
                        </strong>

                        <small>
                            TABLET-003
                        </small>

                    </div>

                    <span class="online">
                        Online
                    </span>

                </div>


            </div>

        </div>

    </div>


</section>



<!-- =====================================================
     GATE
===================================================== -->

<section
    id="gate"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                MONITORING
            </div>

            <h1>
                Gate Monitoring
            </h1>

            <p>
                Monitor student entry through the campus gate.
            </p>

        </div>

    </div>


    <div class="scan-layout">


        <div class="scan-card">

            <div class="gate-heading">
                MAIN ENTRANCE
            </div>

            <p>
                Gate scanner status
            </p>


            <div class="scanner-area">

                <div class="scanner-symbol">
                    ▣
                </div>

                <h2>
                    Scanner Online
                </h2>

                <p>
                    The entrance scanner is ready to record student arrivals.
                </p>

            </div>


            <div class="gate-stat">

                <span>
                    STUDENTS SCANNED TODAY
                </span>

                <strong>
                    6
                </strong>

            </div>

        </div>



        <div class="content-card">


            <div class="card-header">

                <div>

                    <h2>
                        Gate Activity
                    </h2>

                    <p>
                        Recent scans
                    </p>

                </div>

            </div>


            <div class="device-list">

                <div class="device">

                    <div class="device-icon">
                        01
                    </div>

                    <div>

                        <strong>
                            Juan Dela Cruz
                        </strong>

                        <small>
                            07:15 AM
                        </small>

                    </div>

                    <span class="online">
                        Accepted
                    </span>

                </div>


                <div class="device">

                    <div class="device-icon">
                        02
                    </div>

                    <div>

                        <strong>
                            Maria Santos
                        </strong>

                        <small>
                            07:22 AM
                        </small>

                    </div>

                    <span class="online">
                        Accepted
                    </span>

                </div>

            </div>

        </div>

    </div>

</section>



<!-- =====================================================
     CLASSROOMS
===================================================== -->

<section
    id="classrooms"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                MANAGEMENT
            </div>

            <h1>
                Classrooms
            </h1>

            <p>
                Monitor classroom tablets and attendance verification.
            </p>

        </div>


        <button class="primary-button">
            + Add Classroom
        </button>

    </div>


    <div class="classroom-grid">


        <div class="classroom-card">

            <div class="classroom-header">

                <strong>
                    G7-A
                </strong>

                <span class="online">
                    Online
                </span>

            </div>

            <p>
                Grade 7 • Section A
            </p>

            <div class="classroom-number">
                2 / 2
            </div>

            <small>
                Students verified
            </small>

        </div>


        <div class="classroom-card">

            <div class="classroom-header">

                <strong>
                    G7-B
                </strong>

                <span class="online">
                    Online
                </span>

            </div>

            <p>
                Grade 7 • Section B
            </p>

            <div class="classroom-number">
                1 / 1
            </div>

            <small>
                Students verified
            </small>

        </div>


        <div class="classroom-card">

            <div class="classroom-header">

                <strong>
                    G8-A
                </strong>

                <span class="online">
                    Online
                </span>

            </div>

            <p>
                Grade 8 • Section A
            </p>

            <div class="classroom-number">
                1 / 1
            </div>

            <small>
                Students verified
            </small>

        </div>


    </div>

</section>



<!-- =====================================================
     ATTENDANCE
===================================================== -->

<section
    id="attendance"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                RECORDS
            </div>

            <h1>
                Attendance Records
            </h1>

            <p>
                Review and manage student attendance records.
            </p>

        </div>


        <button class="outline-button">
            ↓ Export Report
        </button>

    </div>


    <div class="toolbar">

        <input
            type="text"
            placeholder="Search student...">


        <select>

            <option>
                Today
            </option>

            <option>
                This Week
            </option>

            <option>
                This Month
            </option>

        </select>


        <button class="primary-button">
            Search
        </button>

    </div>


    <div class="content-card">

        <div class="table-container">

            <table>

                <thead>

                <tr>

                    <th>
                        ID
                    </th>

                    <th>
                        STUDENT
                    </th>

                    <th>
                        DATE
                    </th>

                    <th>
                        GATE
                    </th>

                    <th>
                        CLASSROOM
                    </th>

                    <th>
                        STATUS
                    </th>

                </tr>

                </thead>


                <tbody>

                <tr>

                    <td>
                        1
                    </td>

                    <td>
                        Juan Dela Cruz
                    </td>

                    <td>
                        Today
                    </td>

                    <td>
                        07:15 AM
                    </td>

                    <td>
                        07:35 AM
                    </td>

                    <td>

                        <span class="status verified">
                            Verified
                        </span>

                    </td>

                </tr>


                <tr>

                    <td>
                        2
                    </td>

                    <td>
                        Maria Santos
                    </td>

                    <td>
                        Today
                    </td>

                    <td>
                        07:22 AM
                    </td>

                    <td>
                        07:40 AM
                    </td>

                    <td>

                        <span class="status verified">
                            Verified
                        </span>

                    </td>

                </tr>


                </tbody>

            </table>

        </div>

    </div>

</section>



<!-- =====================================================
     STUDENTS
===================================================== -->

<section
    id="students"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                MANAGEMENT
            </div>

            <h1>
                Student Records
            </h1>

            <p>
                Manage registered students and classroom assignments.
            </p>

        </div>


        <button
            class="primary-button"
            onclick="openModal('studentModal')">

            + Register Student

        </button>

    </div>


    <div class="toolbar">

        <input
            type="text"
            placeholder="Search student number or name...">


        <select>

            <option>
                All Grades
            </option>

            <option>
                Grade 7
            </option>

            <option>
                Grade 8
            </option>

            <option>
                Grade 9
            </option>

        </select>


        <button class="primary-button">
            Search
        </button>

    </div>


    <div class="content-card">

        <div class="table-container">

            <table>

                <thead>

                <tr>

                    <th>
                        STUDENT NUMBER
                    </th>

                    <th>
                        STUDENT NAME
                    </th>

                    <th>
                        GRADE
                    </th>

                    <th>
                        SECTION
                    </th>

                    <th>
                        CLASSROOM
                    </th>

                    <th>
                        STATUS
                    </th>

                </tr>

                </thead>


                <tbody>

                <tr>
                    <td>20260001</td>
                    <td>Juan Dela Cruz</td>
                    <td>7</td>
                    <td>A</td>
                    <td>G7-A</td>
                    <td><span class="status active">Active</span></td>
                </tr>

                <tr>
                    <td>20260002</td>
                    <td>Maria Santos</td>
                    <td>7</td>
                    <td>A</td>
                    <td>G7-A</td>
                    <td><span class="status active">Active</span></td>
                </tr>

                <tr>
                    <td>20260003</td>
                    <td>John Reyes</td>
                    <td>7</td>
                    <td>B</td>
                    <td>G7-B</td>
                    <td><span class="status active">Active</span></td>
                </tr>

                <tr>
                    <td>20260004</td>
                    <td>Angela Garcia</td>
                    <td>8</td>
                    <td>A</td>
                    <td>G8-A</td>
                    <td><span class="status active">Active</span></td>
                </tr>

                </tbody>

            </table>

        </div>

    </div>

</section>



<!-- =====================================================
     GUARDIANS
===================================================== -->

<section
    id="guardians"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                MANAGEMENT
            </div>

            <h1>
                Guardian Records
            </h1>

            <p>
                Manage parent and guardian contact information.
            </p>

        </div>

    </div>


    <div class="empty-card">

        <div class="empty-icon">
            ♧
        </div>

        <h2>
            Guardian Management
        </h2>

        <p>
            Guardian information and emergency contacts will be displayed here.
        </p>

    </div>

</section>



<!-- =====================================================
     SMS
===================================================== -->

<section
    id="sms"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                COMMUNICATION
            </div>

            <h1>
                SMS Notifications
            </h1>

            <p>
                Monitor attendance notifications sent to guardians.
            </p>

        </div>

    </div>


    <div class="notification-summary">


        <div>

            <span>
                MESSAGES SENT
            </span>

            <strong>
                0
            </strong>

        </div>


        <div>

            <span>
                DELIVERED
            </span>

            <strong>
                0
            </strong>

        </div>


        <div>

            <span>
                FAILED
            </span>

            <strong>
                0
            </strong>

        </div>


    </div>


    <div class="empty-card">

        <div class="empty-icon">
            ✉
        </div>

        <h2>
            No SMS activity
        </h2>

        <p>
            Notification records will appear here when the system sends
            attendance alerts.
        </p>

    </div>

</section>



<!-- =====================================================
     ANALYTICS
===================================================== -->

<section
    id="analytics"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                REPORTS
            </div>

            <h1>
                Attendance Analytics
            </h1>

            <p>
                Attendance statistics and historical patterns.
            </p>

        </div>


        <button class="outline-button">
            ↓ Generate Report
        </button>

    </div>


    <div class="analysis-grid">


        <div class="analysis-card">

            <span>
                ATTENDANCE RATE
            </span>

            <strong>
                100%
            </strong>

            <small>
                Current period
            </small>

        </div>


        <div class="analysis-card">

            <span>
                PRESENT
            </span>

            <strong>
                6
            </strong>

            <small>
                Students
            </small>

        </div>


        <div class="analysis-card">

            <span>
                ABSENT
            </span>

            <strong>
                0
            </strong>

            <small>
                Students
            </small>

        </div>

    </div>


    <div class="content-card analysis-placeholder">

        <h2>
            Attendance Trend
        </h2>

        <p>
            Attendance charts and historical analysis will appear here.
        </p>

    </div>

</section>



<!-- =====================================================
     ACTIVITY
===================================================== -->

<section
    id="activity"
    class="page">


    <div class="page-header">

        <div>

            <div class="page-label">
                SECURITY
            </div>

            <h1>
                Activity Log
            </h1>

            <p>
                Administrative actions and system events.
            </p>

        </div>

    </div>


    <div class="content-card">


        <div class="table-container">

            <table>

                <thead>

                <tr>

                    <th>
                        TIME
                    </th>

                    <th>
                        USER
                    </th>

                    <th>
                        ACTION
                    </th>

                    <th>
                        MODULE
                    </th>

                    <th>
                        STATUS
                    </th>

                </tr>

                </thead>


                <tbody>

                <tr>

                    <td>
                        08:01 AM
                    </td>

                    <td>
                        Administrator
                    </td>

                    <td>
                        Administrator login
                    </td>

                    <td>
                        Authentication
                    </td>

                    <td>
                        <span class="status verified">
                            Success
                        </span>
                    </td>

                </tr>


                <tr>

                    <td>
                        08:05 AM
                    </td>

                    <td>
                        Administrator
                    </td>

                    <td>
                        Viewed attendance records
                    </td>

                    <td>
                        Attendance
                    </td>

                    <td>
                        <span class="status verified">
                            Success
                        </span>
                    </td>

                </tr>


                </tbody>

            </table>

        </div>

    </div>

</section>



</main>

</div>


<script src="script.js"></script>

</body>

</html>
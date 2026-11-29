<?php

session_start();

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullname = trim($_POST["fullname"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $admin_code = trim($_POST["admin_code"] ?? "");


    if (
        $fullname === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === "" ||
        $admin_code === ""
    ) {

        $error = "Please complete all required fields.";

    }

    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    }

    elseif (strlen($password) < 6) {

        $error = "Password must contain at least 6 characters.";

    }

    elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    }

    elseif ($admin_code !== "DLSUD-ADMIN") {

        $error = "Invalid administrator registration code.";

    }

    else {

        /*
         * TEMPORARY REGISTRATION
         *
         * We are only testing the interface first.
         * Database registration will be connected later.
         */

        $success = "Administrator account created successfully.";

    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Administrator Registration
    </title>

    <link rel="stylesheet" href="style.css">

</head>


<body class="login-page">

    <div class="background-overlay"></div>


    <main class="login-wrapper">

        <section class="login-card">


            <!-- BRAND -->

            <div class="brand">

                <img
                    src="assets/dlsud-logo.png"
                    alt="DLSU-D Logo"
                    class="dlsud-logo"
                >

                <div class="brand-text">

                    <h1>
                        Attendance Monitoring
                    </h1>

                    <p>
                        De La Salle University - Dasmariñas
                    </p>

                </div>

            </div>


            <div class="divider"></div>


            <!-- HEADING -->

            <div class="login-heading">

                <h2>
                    Administrator Registration
                </h2>

                <p>
                    Create an authorized administrator account.
                </p>

            </div>


            <!-- ERROR -->

            <?php if ($error !== ""): ?>

                <div class="alert-error">

                    <?php
                    echo htmlspecialchars($error);
                    ?>

                </div>

            <?php endif; ?>


            <!-- SUCCESS -->

            <?php if ($success !== ""): ?>

                <div class="alert-success">

                    <?php
                    echo htmlspecialchars($success);
                    ?>

                </div>

            <?php endif; ?>


            <!-- FORM -->

            <form
                method="POST"
                class="login-form"
            >


                <div class="input-group">

                    <label>
                        Full Name
                    </label>

                    <input
                        type="text"
                        name="fullname"
                        placeholder="Enter full name"
                        required
                    >

                </div>


                <div class="input-group">

                    <label>
                        Username
                    </label>

                    <input
                        type="text"
                        name="username"
                        placeholder="Create username"
                        required
                    >

                </div>


                <div class="input-group">

                    <label>
                        Email Address
                    </label>

                    <input
                        type="email"
                        name="email"
                        placeholder="administrator@example.com"
                        required
                    >

                </div>


                <div class="input-group">

                    <label>
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Create password"
                        required
                    >

                </div>


                <div class="input-group">

                    <label>
                        Confirm Password
                    </label>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Confirm password"
                        required
                    >

                </div>


                <div class="input-group">

                    <label>
                        Administrator Code
                    </label>

                    <input
                        type="password"
                        name="admin_code"
                        placeholder="Enter administrator code"
                        required
                    >

                </div>


                <button
                    type="submit"
                    class="login-button"
                >

                    Create Administrator Account

                </button>


            </form>


            <!-- BACK -->

            <div class="register-area">

                <span>
                    Already have an account?
                </span>

                <a href="index.php">
                    Back to Login
                </a>

            </div>


            <footer class="login-footer">

                <span>
                    DLSU-D Attendance Monitoring System
                </span>

                <span>
                    © 2026
                </span>

            </footer>


        </section>

    </main>

</body>

</html>
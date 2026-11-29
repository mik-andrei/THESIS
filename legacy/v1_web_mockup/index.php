<?php
session_start();

if (
    isset($_SESSION["admin_logged_in"]) &&
    $_SESSION["admin_logged_in"] === true
) {
    header("Location: dashboard.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    /*
     * TEMPORARY LOGIN
     * We can connect this to SQL Server later.
     */

    if ($username === "admin" && $password === "admin123") {

        $_SESSION["admin_logged_in"] = true;
        $_SESSION["admin_username"] = $username;

        header("Location: dashboard.php");
        exit;

    } else {

        $error = "Invalid username or password.";

    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        DLSU-D Attendance Monitoring System
    </title>

    <!-- CSS -->
    <link
        rel="stylesheet"
        href="style.css?v=2"
    >

</head>


<body class="login-page">


    <!-- =====================================================
         LOGIN CONTAINER
    ====================================================== -->

    <main class="login-wrapper">

        <section class="login-card">


            <!-- =================================================
                 DLSU-D BRAND
            ================================================== -->

            <div class="brand">

                <img
                    src="assets/dlsud-logo.png"
                    alt="De La Salle University - Dasmariñas Logo"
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


            <!-- DIVIDER -->

            <div class="divider"></div>


            <!-- =================================================
                 LOGIN HEADER
            ================================================== -->

            <div class="login-heading">

                <h2>
                    Administrator Login
                </h2>

                <p>
                    Sign in to access the attendance management system.
                </p>

            </div>


            <!-- =================================================
                 ERROR MESSAGE
            ================================================== -->

            <?php if (!empty($error)): ?>

                <div class="alert-error">

                    <?php
                        echo htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        );
                    ?>

                </div>

            <?php endif; ?>


            <!-- =================================================
                 LOGIN FORM
            ================================================== -->

            <form
                method="POST"
                action=""
                class="login-form"
                autocomplete="on"
            >


                <!-- USERNAME -->

                <div class="input-group">

                    <label for="username">
                        Username
                    </label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter your username"
                        autocomplete="username"
                        required
                    >

                </div>


                <!-- PASSWORD -->

                <div class="input-group">

                    <label for="password">
                        Password
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                </div>


                <!-- OPTIONS -->

                <div class="form-options">

                    <label class="remember-me">

                        <input
                            type="checkbox"
                            name="remember"
                        >

                        <span>
                            Remember me
                        </span>

                    </label>

                    <span class="admin-access">
                        Administrator Access
                    </span>

                </div>


                <!-- SIGN IN -->

                <button
                    type="submit"
                    class="login-button"
                >
                    Sign In
                </button>


            </form>


            <!-- =================================================
                 REGISTRATION
            ================================================== -->

            <div class="register-area">

                <span>
                    Don't have an administrator account?
                </span>

                <a href="register.php">
                    Register
                </a>

            </div>


            <!-- =================================================
                 FOOTER
            ================================================== -->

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
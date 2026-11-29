function showPage(pageId, button) {

    const pages = document.querySelectorAll(".page");

    pages.forEach(function(page) {
        page.classList.remove("active-page");
    });


    const selectedPage = document.getElementById(pageId);

    if (selectedPage) {
        selectedPage.classList.add("active-page");
    }


    const buttons = document.querySelectorAll(".nav-item");

    buttons.forEach(function(navButton) {
        navButton.classList.remove("active");
    });


    if (button) {
        button.classList.add("active");
    }
}


/* =====================================================
   CONFIRMATION
===================================================== */

function confirmLogout() {

    return confirm(
        "Are you sure you want to sign out?"
    );

}


/* =====================================================
   CURRENT TIME
===================================================== */

function updateSystemTime() {

    const timeElement =
        document.getElementById("systemTime");

    if (!timeElement) {
        return;
    }

    const now = new Date();

    timeElement.textContent =
        now.toLocaleTimeString([], {
            hour: "2-digit",
            minute: "2-digit"
        });

}

setInterval(updateSystemTime, 1000);
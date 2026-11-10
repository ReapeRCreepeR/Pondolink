function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');

    if (sidebar) {
        sidebar.classList.toggle('active');
    }
}

function displayCurrentDate() {
    const dateElement1 = document.getElementById('currentDate1');
    const dateElement2 = document.getElementById('currentDate2');

    const options = {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    };

    const today = new Date().toLocaleDateString(undefined, options);

    if (dateElement1) {
        dateElement1.textContent = today;
    }

    if (dateElement2) {
        dateElement2.textContent = today;
    }
}

window.addEventListener('DOMContentLoaded', displayCurrentDate);


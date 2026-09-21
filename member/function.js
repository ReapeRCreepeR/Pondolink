    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        sidebar.classList.toggle('active');
    }

    function displayCurrentDate() {
        const dateElement1 = document.getElementById('currentDate1');
        const dateElement2 = document.getElementById('currentDate2');
        const options = { year: 'numeric', month: 'long', day: 'numeric' };
        const today = new Date().toLocaleDateString(undefined, options);
        dateElement1.textContent = today;
        dateElement2.textContent = today;
    }

    window.onload = displayCurrentDate;

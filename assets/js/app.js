// app.js - Main Hybrid Controller
const App = {
    currentSection: 'home',

    init() {
        MainExam.init();
    },

    showSection(sectionId) {
        document.querySelectorAll('.section').forEach(s => s.style.display = 'none');
        const section = document.getElementById('section-' + sectionId);
        if (section) {
            section.style.display = 'block';
            this.currentSection = sectionId;
        }
    },

    selectMode(mode) {
        if (mode === 'main-exam') {
            MainExam.showExamOptions();
        }
    },

    goHome() {
        this.showSection('home');
        // Refresh page to get updated stats
        window.location.href = 'index.php';
    },

    async logout() {
        try {
            await fetch('api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'logout' })
            });
        } catch (e) {
            // ignore
        }
        window.location.href = 'auth.php';
    },

    showLoading(container) {
        if (typeof container === 'string') {
            container = document.getElementById(container);
        }
        if (container) {
            container.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
        }
    }
};

// main-exam.js - Main Exam Module
const MainExam = {
    currentSession: null,
    selectedAnswer: null,
    questionStartTime: null,
    isSubmitted: false,

    async init() {
        await this.checkActiveSession();
    },

    async checkActiveSession() {
        try {
            const res = await fetch('api/exam-session.php?action=check_active');
            const data = await res.json();

            if (data.hasActiveSession && data.session) {
                this.currentSession = data.session;
                this.updateSessionStatus();
            }
        } catch (err) {
            console.error('Session kontrol hatası:', err);
        }
    },

    updateSessionStatus() {
        const statusEl = document.getElementById('main-exam-status');
        if (!statusEl || !this.currentSession) return;

        const pos = this.currentSession.current_position;
        const total = this.currentSession.total_questions || 50;
        const pct = Math.round((pos / total) * 100);

        statusEl.innerHTML = `
            <div class="active-session">
                <h4>Aktif Sınavın</h4>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: ${pct}%"></div>
                </div>
                <p>${pos}/${total} tamamlandı</p>
                <button class="btn btn-success btn-sm" onclick="event.stopPropagation(); MainExam.continueExam()">
                    Kaldığım Yerden Devam Et
                </button>
                <button class="btn btn-outline btn-sm" onclick="event.stopPropagation(); MainExam.confirmNewExam()" style="margin-top:0.5rem;">
                    Yeni Sınav Başlat
                </button>
            </div>
        `;
    },

    showExamOptions() {
        if (this.currentSession) {
            // Has active session - prompt to continue or start new
            this.continueExam();
        } else {
            this.startNewExam();
        }
    },

    confirmNewExam() {
        if (confirm('Aktif sınavınız iptal edilecek. Yeni sınav başlatmak istediğinize emin misiniz?')) {
            this.startNewExam();
        }
    },

    async startNewExam() {
        try {
            const res = await fetch('api/exam-session.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'start_new' })
            });
            const data = await res.json();

            if (data.success) {
                this.currentSession = data.session;
                App.showSection('exam');
                this.loadQuestion();
            } else {
                alert(data.error || 'Sınav başlatılamadı');
            }
        } catch (err) {
            alert('Bağlantı hatası. Lütfen tekrar deneyin.');
            console.error('Sınav başlatma hatası:', err);
        }
    },

    async continueExam() {
        if (!this.currentSession) return;
        App.showSection('exam');
        this.loadQuestion();
    },

    async loadQuestion() {
        if (!this.currentSession) return;

        this.selectedAnswer = null;
        this.isSubmitted = false;
        this.questionStartTime = Date.now();

        const submitBtn = document.getElementById('submit-btn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Cevapla';
        submitBtn.style.display = '';

        document.getElementById('answer-feedback').style.display = 'none';

        const optionsEl = document.getElementById('question-options');
        optionsEl.innerHTML = '<div class="loading"><div class="spinner"></div></div>';

        try {
            const res = await fetch(`api/exam-session.php?action=get_question&session_id=${this.currentSession.id}`);
            const data = await res.json();

            if (data.completed) {
                this.showResults();
                return;
            }

            if (data.error) {
                alert(data.error);
                return;
            }

            this.renderQuestion(data);
        } catch (err) {
            alert('Soru yüklenirken hata oluştu');
            console.error('Soru yükleme hatası:', err);
        }
    },

    renderQuestion(data) {
        const pos = data.position + 1;
        const total = data.total;
        const q = data.question;

        document.getElementById('current-q').textContent = pos;
        document.getElementById('total-q').textContent = total;
        document.getElementById('progress-fill').style.width = ((pos - 1) / total * 100) + '%';
        document.getElementById('question-category').textContent = q.category;
        document.getElementById('question-title').textContent = `${pos}. ${q.question}`;

        const optionsEl = document.getElementById('question-options');
        optionsEl.innerHTML = '';

        const letters = ['A', 'B', 'C', 'D', 'E'];
        for (const letter of letters) {
            if (!q.options[letter]) continue;
            const div = document.createElement('div');
            div.className = 'option-item';
            div.dataset.letter = letter;
            div.onclick = () => this.selectOption(letter);
            div.innerHTML = `
                <span class="option-letter">${letter}</span>
                <span class="option-text">${this.escapeHtml(q.options[letter])}</span>
            `;
            optionsEl.appendChild(div);
        }

        // Update session position for status tracking
        this.currentSession.current_position = data.position;
    },

    selectOption(letter) {
        if (this.isSubmitted) return;

        this.selectedAnswer = letter;
        document.querySelectorAll('.option-item').forEach(el => {
            el.classList.toggle('selected', el.dataset.letter === letter);
        });
        document.getElementById('submit-btn').disabled = false;
    },

    async submitAnswer() {
        if (!this.selectedAnswer || this.isSubmitted) return;

        this.isSubmitted = true;
        const timeSpent = Math.round((Date.now() - this.questionStartTime) / 1000);
        const submitBtn = document.getElementById('submit-btn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Kontrol ediliyor...';

        try {
            const res = await fetch('api/exam-session.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'submit_answer',
                    session_id: this.currentSession.id,
                    answer: this.selectedAnswer,
                    time_spent: timeSpent
                })
            });
            const data = await res.json();

            if (data.error) {
                alert(data.error);
                this.isSubmitted = false;
                submitBtn.disabled = false;
                submitBtn.textContent = 'Cevapla';
                return;
            }

            this.showAnswerFeedback(data);

            // Update session position
            this.currentSession.current_position = data.position;

        } catch (err) {
            alert('Cevap gönderilirken hata oluştu');
            this.isSubmitted = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Cevapla';
            console.error('Cevap gönderme hatası:', err);
        }
    },

    showAnswerFeedback(data) {
        // Highlight correct/wrong options
        document.querySelectorAll('.option-item').forEach(el => {
            el.classList.add('disabled');
            if (el.dataset.letter === data.correct_answer) {
                el.classList.add('correct');
            }
            if (el.dataset.letter === this.selectedAnswer && !data.is_correct) {
                el.classList.add('wrong');
            }
        });

        // Show feedback panel
        const feedbackEl = document.getElementById('answer-feedback');
        const iconEl = document.getElementById('feedback-icon');
        const textEl = document.getElementById('feedback-text');
        const explEl = document.getElementById('feedback-explanation');
        const refEl = document.getElementById('feedback-reference');

        if (data.is_correct) {
            iconEl.textContent = '\u2705';
            textEl.textContent = 'Doğru!';
            textEl.className = 'feedback-text correct';
        } else {
            iconEl.textContent = '\u274C';
            textEl.textContent = `Yanlış! Doğru cevap: ${data.correct_answer}`;
            textEl.className = 'feedback-text wrong';
        }

        explEl.textContent = data.explanation;
        refEl.textContent = data.reference ? `Kaynak: ${data.reference}` : '';

        document.getElementById('submit-btn').style.display = 'none';
        feedbackEl.style.display = 'block';

        // If exam completed, change button
        if (data.is_completed) {
            feedbackEl.querySelector('.btn').textContent = 'Sonuçları Gör';
            feedbackEl.querySelector('.btn').onclick = () => this.showFinalResults(data);
        }
    },

    nextQuestion() {
        this.loadQuestion();
    },

    showFinalResults(data) {
        this.showResults();
    },

    async showResults() {
        App.showSection('results');

        if (!this.currentSession) return;

        try {
            const res = await fetch(`api/exam-session.php?action=get_results&session_id=${this.currentSession.id}`);
            const data = await res.json();

            if (data.error) {
                alert(data.error);
                App.goHome();
                return;
            }

            this.renderResults(data);
        } catch (err) {
            console.error('Sonuç yükleme hatası:', err);
        }
    },

    renderResults(data) {
        // Score circle
        const pct = data.final_score;
        const circleEl = document.getElementById('score-circle');
        circleEl.style.background = `conic-gradient(var(--primary) ${pct * 3.6}deg, #e0e0e0 ${pct * 3.6}deg)`;
        document.getElementById('score-value').textContent = pct + '%';

        // Summary
        const summaryEl = document.getElementById('results-summary');
        summaryEl.innerHTML = `
            <div class="summary-item">
                <span>Toplam Soru</span>
                <strong>${data.total_questions}</strong>
            </div>
            <div class="summary-item">
                <span>Doğru Cevap</span>
                <strong style="color: var(--success)">${data.correct_count}</strong>
            </div>
            <div class="summary-item">
                <span>Yanlış Cevap</span>
                <strong style="color: var(--danger)">${data.total_questions - data.correct_count}</strong>
            </div>
            <div class="summary-item">
                <span>Başarı Oranı</span>
                <strong style="color: var(--primary)">${data.final_score}%</strong>
            </div>
        `;

        // Category breakdown
        const breakdownEl = document.getElementById('category-breakdown');
        let breakdownHTML = '<h3>Kategori Bazlı Sonuçlar</h3>';

        for (const cat of data.category_stats) {
            if (cat.total === 0) continue;
            const catPct = Math.round((cat.correct / cat.total) * 100);
            const barColor = catPct >= 70 ? 'var(--success)' : catPct >= 50 ? 'var(--warning)' : 'var(--danger)';
            breakdownHTML += `
                <div class="category-stat">
                    <div class="category-stat-header">
                        <span class="category-stat-name">${this.escapeHtml(cat.name)}</span>
                        <span class="category-stat-score">${cat.correct}/${cat.total} (${catPct}%)</span>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: ${catPct}%; background: ${barColor}"></div>
                    </div>
                </div>
            `;
        }

        breakdownEl.innerHTML = breakdownHTML;

        // Clear session reference
        this.currentSession = null;
    },

    pauseExam() {
        if (!this.currentSession) return;

        fetch('api/exam-session.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'pause' })
        }).catch(console.error);

        App.goHome();
    },

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
};

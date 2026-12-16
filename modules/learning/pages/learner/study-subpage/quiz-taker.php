<?php
include_once __DIR__ . '/../../../classes/Employee.php';
require_once dirname(__DIR__, 3) . '/classes/quizsession.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

/**
 * Redirect from a page that renders inside the layout shell. This page is
 * included after includes/header.php has already been echoed, so a Location
 * header is usually impossible ("headers already sent"). When that happens,
 * fall back to a client-side redirect instead of emitting a PHP warning.
 */
if (!function_exists('ld_study_redirect')) {
    function ld_study_redirect(string $url): void
    {
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }

        echo '<script>window.location.replace(' . json_encode($url) . ');</script>';
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url, ENT_QUOTES) . '"></noscript>';
        exit;
    }
}

$employeeClass = new Employee();
$learnerId = (int) ($employeeClass->getEmployeeId() ?? 0);

$sessionId = (int) ($_GET['session_id'] ?? 0);
$quizId = (int) ($_GET['quiz_id'] ?? 0);
$courseId = (int) ($_GET['course_id'] ?? 0);

$session = null;
$quiz = null;
$course = null;
$learnerDisplayName = 'Learner';

try {
    $database = new Database();
    $pdo = $database->getConnection();
    $quizSession = new QuizSession($pdo);

    // If no session_id, we need to start a new session
    if ($sessionId <= 0 && $quizId > 0) {
        $result = $quizSession->start($learnerId, 'quiz', $quizId);
        if (!empty($result['success'])) {
            $sessionId = (int) $result['session_id'];
        } else {
            // Failed to start — redirect back to quiz intro
            ld_study_redirect('?page=learner/study-subpage/quiz&quiz_id=' . $quizId . '&course_id=' . $courseId . '&error=' . urlencode($result['message'] ?? 'Failed to start'));
        }
    }

    // Load session
    $sessionStmt = $pdo->prepare("SELECT * FROM ld_quiz_session WHERE id = :id AND learner_id = :learner_id LIMIT 1");
    $sessionStmt->execute([':id' => $sessionId, ':learner_id' => $learnerId]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$session) {
        ld_study_redirect('?page=learner/study');
    }

    // If already submitted, redirect to review
    if ($session['status'] !== 'in_progress') {
        ld_study_redirect('?page=learner/study-subpage/quiz-review&session_id=' . $sessionId . '&course_id=' . $courseId);
    }

    $quizId = (int) $session['reference_id'];
    if (!$courseId) {
        // Get course from quiz
        $courseStmt = $pdo->prepare("SELECT m.course_id FROM ld_quiz q JOIN ld_module m ON m.id = q.module_id WHERE q.id = :quiz_id LIMIT 1");
        $courseStmt->execute([':quiz_id' => $quizId]);
        $courseId = (int) $courseStmt->fetchColumn();
    }

    // Load quiz details
    $quizStmt = $pdo->prepare("SELECT q.*, m.title AS module_title, c.title AS course_title FROM ld_quiz q JOIN ld_module m ON m.id = q.module_id JOIN ld_course c ON c.id = m.course_id WHERE q.id = :id LIMIT 1");
    $quizStmt->execute([':id' => $quizId]);
    $quiz = $quizStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $courseStmt = $pdo->prepare("SELECT id, title FROM ld_course WHERE id = :id LIMIT 1");
    $courseStmt->execute([':id' => $courseId]);
    $course = $courseStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // Watermark identity (display name only; used in exam-mode overlay)
    $nameStmt = $pdo->prepare(
        "SELECT CONCAT_WS(' ', NULLIF(first_name, ''), NULLIF(last_name, '')) AS full_name
           FROM em_employees WHERE employee_id = :lid LIMIT 1"
    );
    $nameStmt->execute([':lid' => $learnerId]);
    $learnerDisplayName = trim((string) ($nameStmt->fetchColumn() ?: 'Learner')) ?: 'Learner';

    // Questions are delivered one at a time by get-quiz-question.php; the
    // full question set is never rendered into this page.

    // Timer values — computed client-side using browser clock
    $quizDurationSeconds = $session['duration_seconds'] !== null && (int) $session['duration_seconds'] > 0
        ? (int) $session['duration_seconds']
        : null;
    $sessionStartedAt = $session['started_at'] ?? null;

} catch (Throwable $e) {
    ld_study_redirect('?page=learner/study');
}
?>
<div class="module-content" id="quiz-root">
    <!-- Sticky bar: quiz info + timer + submit -->
    <div class="quiz-bar">
        <div class="quiz-bar-info">
            <h2 class="quiz-bar-title"><?= htmlspecialchars($quiz['title'] ?? 'Quiz') ?></h2>
            <span class="quiz-bar-sub"><?= htmlspecialchars($course['title'] ?? '') ?></span>
        </div>
        <div class="quiz-bar-actions">
            <div id="exam-strikes-pill" class="quiz-timer" style="display:none; color:#dc3545;" title="Leaving the quiz, switching tabs, or copying content counts as a strike. 3 strikes auto-submits your quiz.">Strikes: 0/3</div>
            <div id="timer-display" class="quiz-timer"><?php if ($quizDurationSeconds !== null): ?>--:--<?php else: ?>&infin;<?php endif; ?></div>
            <button type="button" id="submit-quiz-btn" class="quiz-btn quiz-btn-primary">
                <i class="fas fa-paper-plane"></i> Submit Quiz
            </button>
        </div>
    </div>

    <div class="quiz-layout">
        <!-- Current question (fetched one at a time) -->
        <div id="question-stage">
            <p style="color:#666; padding:1rem;">Loading question…</p>
        </div>

        <!-- Navigator Sidebar -->
        <aside class="quiz-nav-panel">
            <h3>Question Navigator</h3>
            <div id="question-nav" class="quiz-nav-grid"></div>
            <div class="quiz-nav-legend">
                <div class="quiz-nav-legend-row"><span class="quiz-nav-swatch answered"></span> Answered</div>
                <div class="quiz-nav-legend-row"><span class="quiz-nav-swatch"></span> Not Answered</div>
                <div class="quiz-nav-legend-row"><span class="quiz-nav-swatch marked"></span> Marked for Review</div>
            </div>
            <div class="quiz-nav-count"><b id="answered-count">0</b> / <span id="total-count">0</span> answered</div>
        </aside>
    </div>
</div>

<!-- Identity watermark (visible in exam mode; deters screenshot sharing) -->
<div id="exam-watermark" aria-hidden="true"></div>

<!-- Exam Mode overlay: fullscreen + anti-copy + disturbance strikes -->
<style>
    body.exam-mode { overscroll-behavior: none; }
    body:not(.exam-mode) .quiz-layout,
    body:not(.exam-mode) .quiz-bar { pointer-events: none; }
    body.exam-mode .quiz-q-text,
    body.exam-mode .quiz-options,
    body.exam-mode .quiz-bar-title,
    body.exam-mode .quiz-bar-sub,
    body.exam-mode .quiz-nav-panel {
        -webkit-user-select: none;
        user-select: none;
        -webkit-touch-callout: none;
    }
    @media print {
        body.exam-mode .module-content { display: none !important; }
    }
    #exam-watermark {
        display: none;
        position: fixed; inset: 0; z-index: 9000;
        pointer-events: none; overflow: hidden;
    }
    body.exam-mode #exam-watermark { display: block; }
    #exam-watermark span {
        position: absolute;
        transform: rotate(-28deg);
        font-size: 1.35rem; font-weight: 700;
        color: rgba(32, 0, 130, 0.07);
        white-space: nowrap;
        user-select: none;
    }
    #exam-overlay, #exam-warning {
        position: fixed; inset: 0; z-index: 20000;
        display: flex; align-items: center; justify-content: center;
        background: rgba(18, 16, 40, 0.88); padding: 1rem;
    }
    #exam-warning[hidden] { display: none !important; }
    .exam-card {
        max-width: 540px; width: 100%; background: var(--surface, #fff);
        border-radius: 14px; box-shadow: 0 16px 50px rgba(0,0,0,0.35);
        padding: 2rem; text-align: center;
    }
    .exam-card h2 { margin: 0 0 0.75rem 0; }
    .exam-card ul { text-align: left; margin: 0 0 1rem 1.1rem; color: #444; }
    .exam-card li { margin-bottom: 0.4rem; }
    .exam-honor {
        display: flex; gap: 0.6rem; align-items: flex-start; text-align: left;
        background: #f6f6fb; border: 1px solid #e2e2ef; border-radius: 10px;
        padding: 0.85rem 1rem; margin: 0 0 1.25rem 0; cursor: pointer;
    }
    .exam-honor input { margin-top: 0.2rem; }
</style>
<div id="exam-overlay" role="dialog" aria-modal="true" aria-labelledby="exam-overlay-title">
    <div class="exam-card">
        <div style="font-size:2.6rem; color:var(--primary); margin-bottom:0.75rem;"><i class="fas fa-lock"></i></div>
        <h2 id="exam-overlay-title">Exam mode</h2>
        <p style="color:#666; margin-bottom:1rem;">This quiz runs in fullscreen exam mode:</p>
        <ul>
            <li>Copying, selecting, and right-clicking quiz content are disabled.</li>
            <li>Switching tabs, leaving fullscreen, or losing focus counts as a <strong>strike</strong> (recorded on the server — reloading does not reset them).</li>
            <li><strong>3 strikes auto-submit your quiz.</strong> Make sure you are ready before starting.</li>
        </ul>
        <label class="exam-honor" for="exam-honor-checkbox">
            <input type="checkbox" id="exam-honor-checkbox" />
            <span>I will answer this quiz on my own, without copying questions or using unauthorized help.</span>
        </label>
        <button type="button" id="exam-start-btn" class="quiz-btn quiz-btn-primary" style="padding:0.8rem 1.8rem;" disabled>
            <i class="fas fa-expand"></i> Start exam in fullscreen
        </button>
        <p style="color:#999; font-size:0.85rem; margin-top:1rem;">On devices without fullscreen support (some phones), the exam still runs full-screen with focus tracking.</p>
    </div>
</div>
<div id="exam-warning" role="alertdialog" aria-modal="true" aria-labelledby="exam-warning-title" hidden>
    <div class="exam-card">
        <div style="font-size:2.6rem; color:#dc3545; margin-bottom:0.75rem;"><i class="fas fa-triangle-exclamation"></i></div>
        <h2 id="exam-warning-title">Warning — strike recorded</h2>
        <p id="exam-warning-message" style="color:#666; margin-bottom:1rem;"></p>
        <p style="color:#666; margin-bottom:1.25rem;"><strong id="exam-warning-count"></strong></p>
        <button type="button" id="exam-resume-btn" class="quiz-btn quiz-btn-primary" style="padding:0.8rem 1.8rem;">I understand — continue</button>
    </div>
</div>

<!-- Confirm Submit Modal -->
<div id="confirm-modal" class="modal-overlay ld-modal-scrim" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title" style="display:none; z-index:10000; padding:2rem;">
    <div class="ld-modal-panel ld-modal-confirm" style="max-width:450px; width:100%; background:var(--surface, #fff); border-radius:12px; box-shadow:0 10px 40px rgba(0,0,0,0.2); padding:2rem; text-align:center;">
        <div style="font-size:3rem; color:#ffc107; margin-bottom:1rem;"><i class="fas fa-exclamation-triangle"></i></div>
        <h2 id="confirm-modal-title" style="margin:0 0 0.5rem 0;">Submit Quiz?</h2>
        <p id="confirm-message" style="color:#666; margin-bottom:1.5rem;"></p>
        <div class="ld-modal-actions" style="display:flex; gap:1rem; justify-content:center;">
            <button type="button" id="cancel-submit" style="padding:0.75rem 1.5rem; background:#ccc; color:#333; border:none; border-radius:6px; cursor:pointer; font-weight:500;">Cancel</button>
            <button type="button" id="confirm-submit" style="padding:0.75rem 1.5rem; background:var(--primary); color:#fff; border:none; border-radius:6px; cursor:pointer; font-weight:700;">Submit</button>
        </div>
    </div>
</div>

<script>
(function() {
    var sessionId = <?= (int) $sessionId ?>;
    var courseId = <?= (int) $courseId ?>;
    var quizId = <?= (int) $quizId ?>;
    var quizDuration = <?= $quizDurationSeconds !== null ? $quizDurationSeconds : 'null' ?>;
    var sessionStartStr = <?= $sessionStartedAt ? "'" . htmlspecialchars($sessionStartedAt) . "'" : 'null' ?>;
    var learnerName = <?= json_encode($learnerDisplayName) ?>;

    var currentIndex = 0;
    var totalQuestions = 0;
    var questionCache = {};   // index -> fetched question payload
    var answersState = {};    // question_id -> {selected_option_id, text_answer, is_marked_for_review}
    var timerInterval = null;
    var pendingTextSave = null;
    var textSaveTimer = null;

    // ── Timer ────────────────────────────────────────────────────────────────
    function getRemaining() {
        if (quizDuration === null || !sessionStartStr) return null;
        var sessionStartMs = new Date(sessionStartStr.replace(' ', 'T')).getTime();
        var elapsedSec = Math.floor((Date.now() - sessionStartMs) / 1000);
        return Math.max(0, quizDuration - elapsedSec);
    }

    function updateTimerDisplay() {
        var rem = getRemaining();
        var display = document.getElementById('timer-display');
        if (rem === null) { display.textContent = '\u221E'; return; }
        var mins = Math.floor(rem / 60);
        var secs = rem % 60;
        display.textContent = (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
        display.style.color = rem < 60 ? '#dc3545' : 'var(--primary)';
        return rem;
    }

    if (quizDuration !== null) {
        updateTimerDisplay();
        timerInterval = setInterval(function() {
            var rem = updateTimerDisplay();
            if (rem !== null && rem <= 0) {
                clearInterval(timerInterval);
                doSubmit(true);
            }
        }, 1000);
    }

    // ── Server calls ─────────────────────────────────────────────────────────
    function fetchQuestion(index) {
        if (questionCache[index]) return Promise.resolve(questionCache[index]);
        return fetch('pages/learner/study-subpage/ajax/progress/get-quiz-question.php?session_id=' + sessionId + '&index=' + index, { credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || !res.data.success) throw new Error(res.data.message || 'Unable to load the question.');
                questionCache[index] = res.data;
                totalQuestions = res.data.total;
                return res.data;
            });
    }

    function fetchStatus() {
        return fetch('pages/learner/study-subpage/ajax/progress/get-quiz-status.php?session_id=' + sessionId, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success) {
                    totalQuestions = (data.items || []).length;
                    (data.items || []).forEach(function (item) {
                        answersState[item.question_id] = {
                            selected_option_id: item.answered ? (answersState[item.question_id] || {}).selected_option_id || null : null,
                            text_answer: (answersState[item.question_id] || {}).text_answer || null,
                            is_marked_for_review: !!item.is_marked_for_review,
                            answered: !!item.answered
                        };
                    });
                    if (typeof data.strike_count === 'number') {
                        serverStrikeCount = data.strike_count;
                        examUpdatePill();
                    }
                }
                return data;
            })
            .catch(function () { return null; });
    }

    function saveAnswerRequest(questionId, selectedOptionId, textAnswer) {
        var body = new URLSearchParams({
            session_id: sessionId,
            question_id: questionId,
            selected_option_id: selectedOptionId === null || selectedOptionId === undefined ? '' : selectedOptionId,
            text_answer: textAnswer || ''
        });
        return fetch('pages/learner/study-subpage/ajax/progress/save-quiz-answer.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body,
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.success) {
                if (!answersState[questionId]) answersState[questionId] = {};
                answersState[questionId].selected_option_id = selectedOptionId;
                if (textAnswer !== null && textAnswer !== undefined) {
                    answersState[questionId].text_answer = textAnswer;
                }
                answersState[questionId].answered = selectedOptionId !== null && selectedOptionId !== undefined
                    ? true
                    : (typeof textAnswer === 'string' && textAnswer.trim() !== '');
                // Keep cached question payloads in sync for revisits.
                Object.keys(questionCache).forEach(function (idx) {
                    var cached = questionCache[idx];
                    if (cached && cached.question && cached.question.id === questionId && cached.answer) {
                        cached.answer.selected_option_id = selectedOptionId;
                        if (textAnswer !== null && textAnswer !== undefined) {
                            cached.answer.text_answer = textAnswer;
                        }
                    }
                });
                updateAnsweredCount();
            }
            return data;
        });
    }

    function flushTextSave() {
        if (!pendingTextSave) return Promise.resolve();
        var pending = pendingTextSave;
        pendingTextSave = null;
        if (textSaveTimer) { clearTimeout(textSaveTimer); textSaveTimer = null; }
        return saveAnswerRequest(pending.questionId, null, pending.text).catch(function () { return null; });
    }

    // ── Rendering (one question at a time; text via textContent) ─────────────
    function answeredCount() {
        var count = 0;
        Object.keys(answersState).forEach(function (qid) {
            if (answersState[qid] && answersState[qid].answered) count++;
        });
        return count;
    }

    function updateAnsweredCount() {
        var el = document.getElementById('answered-count');
        if (el) el.textContent = answeredCount();
        var totalEl = document.getElementById('total-count');
        if (totalEl) totalEl.textContent = totalQuestions;
    }

    function paintNavigator() {
        var nav = document.getElementById('question-nav');
        if (!nav) return;
        nav.textContent = '';
        for (var i = 0; i < totalQuestions; i++) {
            (function (index) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'nav-q-btn' + (index === currentIndex ? ' active' : '');
                btn.textContent = index + 1;
                var payload = questionCache[index];
                var qid = payload ? payload.question.id : null;
                var state = qid ? answersState[qid] : null;
                var marked = !!(state && state.is_marked_for_review);
                var answered = !!(state && state.answered);
                btn.style.borderColor = marked ? '#ffc107' : (answered ? 'var(--primary)' : '#ddd');
                btn.style.background = answered ? 'rgba(32,0,130,0.08)' : '#fff';
                btn.style.color = marked ? '#000' : (answered ? 'var(--primary)' : '#333');
                btn.addEventListener('click', function () { goToQuestion(index); });
                nav.appendChild(btn);
            })(i);
        }
        updateAnsweredCount();
    }

    function renderQuestion(data) {
        var stage = document.getElementById('question-stage');
        stage.textContent = '';
        var q = data.question;
        var answer = data.answer || {};
        var existingState = answersState[q.id] || {};
        var syncedSelected = answer.selected_option_id !== null && answer.selected_option_id !== undefined
            ? answer.selected_option_id
            : (existingState.selected_option_id || null);
        var syncedText = typeof answer.text_answer === 'string' && answer.text_answer !== ''
            ? answer.text_answer
            : (existingState.text_answer || null);
        answersState[q.id] = {
            selected_option_id: syncedSelected,
            text_answer: syncedText,
            is_marked_for_review: answer.is_marked_for_review !== undefined
                ? !!answer.is_marked_for_review
                : !!existingState.is_marked_for_review,
            answered: syncedSelected !== null
                || (typeof syncedText === 'string' && syncedText.trim() !== '')
                || !!existingState.answered
        };

        var wrap = document.createElement('div');
        wrap.className = 'quiz-question';
        wrap.id = 'question-' + q.id;

        var head = document.createElement('div');
        head.className = 'quiz-q-head';
        var meta = document.createElement('div');
        meta.className = 'quiz-q-meta';
        var num = document.createElement('span');
        num.className = 'quiz-q-num';
        num.textContent = data.index + 1;
        var typeEl = document.createElement('span');
        typeEl.className = 'quiz-q-type';
        typeEl.textContent = String(q.type || '').replace(/_/g, ' ');
        meta.appendChild(num);
        meta.appendChild(typeEl);

        var markBtn = document.createElement('button');
        markBtn.type = 'button';
        markBtn.className = 'mark-review-btn';
        var markedNow = !!answersState[q.id].is_marked_for_review;
        markBtn.style.background = markedNow ? '#ffc107' : '#f0f0f0';
        markBtn.style.color = markedNow ? '#000' : '#666';
        markBtn.innerHTML = '<i class="fas fa-flag"></i> ' + (markedNow ? 'Unmark' : 'Mark for Review');
        markBtn.addEventListener('click', function () {
            var isMarked = !answersState[q.id].is_marked_for_review;
            var body = new URLSearchParams({ session_id: sessionId, question_id: q.id, marked: isMarked ? '1' : '0' });
            fetch('pages/learner/study-subpage/ajax/progress/mark-for-review.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body,
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res && res.success) {
                    answersState[q.id].is_marked_for_review = isMarked;
                    markBtn.style.background = isMarked ? '#ffc107' : '#f0f0f0';
                    markBtn.style.color = isMarked ? '#000' : '#666';
                    markBtn.innerHTML = '<i class="fas fa-flag"></i> ' + (isMarked ? 'Unmark' : 'Mark for Review');
                    paintNavigator();
                }
            });
        });

        head.appendChild(meta);
        head.appendChild(markBtn);
        wrap.appendChild(head);

        var textEl = document.createElement('p');
        textEl.className = 'quiz-q-text';
        textEl.textContent = q.text;
        wrap.appendChild(textEl);

        var isTextQuestion = q.type === 'short_answer' || q.type === 'long_answer';
        if (isTextQuestion) {
            var textarea = document.createElement('textarea');
            textarea.className = 'quiz-text-answer';
            textarea.rows = q.type === 'long_answer' ? 6 : 3;
            textarea.maxLength = 5000;
            textarea.placeholder = 'Type your answer…';
            textarea.value = answersState[q.id].text_answer || '';
            textarea.style.width = '100%';
            textarea.style.padding = '0.7rem';
            textarea.style.borderRadius = '8px';
            textarea.style.border = '1px solid #ccc';
            textarea.addEventListener('input', function () {
                pendingTextSave = { questionId: q.id, text: textarea.value };
                if (textSaveTimer) clearTimeout(textSaveTimer);
                textSaveTimer = setTimeout(function () { flushTextSave(); }, 800);
            });
            textarea.addEventListener('blur', function () {
                pendingTextSave = { questionId: q.id, text: textarea.value };
                flushTextSave();
            });
            wrap.appendChild(textarea);
        } else {
            var optionsBox = document.createElement('div');
            optionsBox.className = 'quiz-options';
            (data.options || []).forEach(function (opt) {
                var label = document.createElement('label');
                var isSelected = answersState[q.id].selected_option_id === opt.id;
                label.className = 'quiz-option' + (isSelected ? ' is-selected' : '');
                var input = document.createElement('input');
                input.type = q.type === 'multiple_choice' ? 'checkbox' : 'radio';
                input.name = 'answer[' + q.id + ']' + (q.type === 'multiple_choice' ? '[]' : '');
                input.value = opt.id;
                input.checked = isSelected;
                input.addEventListener('change', function () {
                    var value = input.type === 'checkbox'
                        ? (input.checked ? parseInt(input.value, 10) : null)
                        : parseInt(input.value, 10);
                    if (input.type === 'checkbox' && !input.checked) {
                        value = null;
                    }
                    saveAnswerRequest(q.id, value, null);
                    optionsBox.querySelectorAll('label').forEach(function (l) {
                        l.classList.remove('is-selected');
                        l.style.background = '#f9f9f9';
                        l.style.borderColor = 'transparent';
                    });
                    if (input.checked) {
                        label.classList.add('is-selected');
                        label.style.background = 'rgba(32,0,130,0.08)';
                        label.style.borderColor = 'var(--primary)';
                    }
                    paintNavigator();
                });
                var span = document.createElement('span');
                span.textContent = opt.text;
                label.appendChild(input);
                label.appendChild(span);
                optionsBox.appendChild(label);
            });
            wrap.appendChild(optionsBox);
        }

        var navRow = document.createElement('div');
        navRow.className = 'quiz-nav-row';
        var prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'nav-prev-btn quiz-btn quiz-btn-ghost';
        prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i> Previous';
        prevBtn.disabled = data.index === 0;
        prevBtn.addEventListener('click', function () { goToQuestion(data.index - 1); });

        navRow.appendChild(prevBtn);
        if (data.index < data.total - 1) {
            var nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'nav-next-btn quiz-btn quiz-btn-primary';
            nextBtn.innerHTML = 'Next <i class="fas fa-chevron-right"></i>';
            nextBtn.addEventListener('click', function () { goToQuestion(data.index + 1); });
            navRow.appendChild(nextBtn);
        } else {
            var finishBtn = document.createElement('button');
            finishBtn.type = 'button';
            finishBtn.className = 'quiz-btn quiz-btn-primary';
            finishBtn.innerHTML = '<i class="fas fa-check"></i> Finish';
            finishBtn.addEventListener('click', function () { showConfirm(); });
            navRow.appendChild(finishBtn);
        }
        wrap.appendChild(navRow);
        stage.appendChild(wrap);
        paintNavigator();
    }

    function goToQuestion(index) {
        if (index < 0 || index >= totalQuestions) return;
        flushTextSave().then(function () {
            return fetchQuestion(index);
        }).then(function (data) {
            currentIndex = index;
            renderQuestion(data);
        }).catch(function (error) {
            var stage = document.getElementById('question-stage');
            if (stage) stage.textContent = error.message || 'Unable to load the question.';
        });
    }

    // ── Submit ───────────────────────────────────────────────────────────────
    var confirmModal = document.getElementById('confirm-modal');
    var confirmMsg = document.getElementById('confirm-message');

    function showConfirm() {
        flushTextSave().then(function () {
            var unanswered = totalQuestions - answeredCount();
            confirmMsg.textContent = unanswered > 0
                ? 'You have ' + unanswered + ' unanswered question' + (unanswered !== 1 ? 's' : '') + '. Are you sure you want to submit?'
                : 'All questions answered. Ready to submit?';
            confirmModal.style.display = 'block';
        });
    }

    document.getElementById('submit-quiz-btn').addEventListener('click', showConfirm);
    document.getElementById('cancel-submit').addEventListener('click', function() { confirmModal.style.display = 'none'; });
    confirmModal.addEventListener('click', function(e) { if (e.target === this) this.style.display = 'none'; });

    document.getElementById('confirm-submit').addEventListener('click', function() {
        doSubmit(false);
    });

    function doSubmit(expired) {
        if (timerInterval) clearInterval(timerInterval);
        confirmModal.style.display = 'none';

        var body = new URLSearchParams({
            session_id: sessionId,
            course_id: courseId,
            quiz_id: quizId
        });

        var url = expired
            ? 'pages/learner/study-subpage/ajax/progress/auto-submit-quiz.php'
            : 'pages/learner/study-subpage/ajax/progress/submit-quiz-answer.php';

        flushTextSave().then(function () {
            return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body, credentials: 'same-origin' });
        })
            .then(function(response) {
                return response.text().then(function(text) {
                    var data = null;
                    try {
                        data = JSON.parse(text);
                    } catch (parseError) {
                        data = null;
                    }

                    if (!response.ok || !data || !data.success) {
                        var submitError = new Error(
                            data && data.message
                                ? data.message
                                : 'Quiz submission returned an invalid response.'
                        );
                        submitError.response = {
                            status: response.status,
                            statusText: response.statusText,
                            body: data || text,
                            rawBody: text
                        };
                        throw submitError;
                    }

                    return data;
                });
            })
            .then(function(data) {
                if (data.pending_review) {
                    alert(data.message || 'Submitted — written answers are awaiting trainer grading.');
                } else if (data.warning) {
                    alert(data.warning);
                }
                window.location.href = '?page=learner/study-subpage/quiz-review&session_id=' + sessionId + '&course_id=' + courseId;
            })
            .catch(function(error) {
                console.error('[learning] Quiz submission request failed.');
                console.error('Session ID:', sessionId);
                console.error('Endpoint:', url);
                console.error('Error:', error.message);
                if (error.response) {
                    console.error('HTTP status:', error.response.status, error.response.statusText);
                    console.error('Response body:', error.response.rawBody);
                } else {
                    console.error('Network/client error:', error);
                }

                fetch('pages/learner/study-subpage/ajax/progress/get-quiz-status.php?session_id=' + encodeURIComponent(sessionId))
                    .then(function(response) {
                        return response.text().then(function(text) {
                            var status;
                            try {
                                status = JSON.parse(text);
                            } catch (statusParseError) {
                                console.error('[learning] Could not parse quiz status response:', text);
                                throw statusParseError;
                            }
                            if (!response.ok) {
                                console.error('[learning] Quiz status HTTP error:', response.status, text);
                            }
                            return status;
                        });
                    })
                    .then(function(status) {
                        if (status.success && status.status !== 'in_progress') {
                            window.location.href = '?page=learner/study-subpage/quiz-review&session_id=' + sessionId + '&course_id=' + courseId;
                            return;
                        }

                        alert(error.message || 'Unable to submit quiz. Please try again.');
                    })
                    .catch(function(statusError) {
                        console.error('[learning] Failed to check quiz submission status:', statusError);
                        alert(error.message || 'Unable to submit quiz. Please try again.');
                    });
            });
    }

    // ── Exam mode: fullscreen popup, anti-copy, disturbance strikes ──────────
    // Deterrent layer only: determined users can still screenshot or use a
    // second device. Real protection stays server-side (per-session shuffled
    // questions, answers saved server-side, authoritative timer/auto-submit,
    // one-question-at-a-time delivery, persisted strike events).
    var EXAM_MAX_STRIKES = 3;
    var examStarted = false;
    var examDone = false;
    var serverStrikeCount = 0;
    var examLastStrikeAt = 0;
    var examOverlay = document.getElementById('exam-overlay');
    var examWarning = document.getElementById('exam-warning');
    var examWarningMessage = document.getElementById('exam-warning-message');
    var examWarningCount = document.getElementById('exam-warning-count');
    var examStrikesPill = document.getElementById('exam-strikes-pill');
    var quizRoot = document.getElementById('quiz-root');

    function examLogEvent(type, details) {
        var body = new URLSearchParams({ session_id: sessionId, event_type: type });
        if (details) body.set('details', JSON.stringify(details));
        return fetch('pages/learner/study-subpage/ajax/progress/log-exam-event.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body,
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).catch(function () { return null; });
    }

    function examRequestFullscreen() {
        var el = document.documentElement;
        var request = el.requestFullscreen || el.webkitRequestFullscreen;
        if (!request) return Promise.resolve(false);
        try {
            var result = request.call(el);
            if (result && typeof result.then === 'function') {
                return result.then(function () { return true; }).catch(function () { return false; });
            }
            return Promise.resolve(true);
        } catch (e) {
            return Promise.resolve(false);
        }
    }

    function examInFullscreen() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement);
    }

    function examUpdatePill() {
        if (examStrikesPill) {
            examStrikesPill.style.display = examStarted ? '' : 'none';
            examStrikesPill.textContent = 'Strikes: ' + serverStrikeCount + '/' + EXAM_MAX_STRIKES;
        }
    }

    function examBuildWatermark() {
        var wm = document.getElementById('exam-watermark');
        if (!wm || wm.childElementCount > 0) return;
        var label = learnerName + ' · Session #' + sessionId;
        for (var row = 0; row < 7; row++) {
            for (var col = 0; col < 3; col++) {
                var span = document.createElement('span');
                span.textContent = label;
                span.style.left = (col * 38 + (row % 2) * 14) + '%';
                span.style.top = (row * 15) + '%';
                wm.appendChild(span);
            }
        }
    }

    function examStrike(reason, eventType) {
        if (!examStarted || examDone) return;
        var now = Date.now();
        if (now - examLastStrikeAt < 1500) return; // debounce blur+visibility double-fire
        examLastStrikeAt = now;

        examLogEvent(eventType, { reason: reason }).then(function (res) {
            if (res && typeof res.strike_count === 'number') {
                serverStrikeCount = res.strike_count;
            } else {
                serverStrikeCount++;
            }
            examUpdatePill();

            if (serverStrikeCount >= EXAM_MAX_STRIKES) {
                examDone = true;
                examWarning.hidden = true;
                alert('Exam mode: 3 strikes recorded (' + reason + '). Your quiz has been auto-submitted.');
                if (examInFullscreen() && document.exitFullscreen) {
                    document.exitFullscreen().catch(function () {});
                }
                doSubmit(true);
                return;
            }

            examWarningMessage.textContent = reason;
            examWarningCount.textContent = 'Strike ' + serverStrikeCount + ' of ' + EXAM_MAX_STRIKES + ' — recorded on the server.';
            examWarning.hidden = false;
        });
    }

    if (quizRoot && 'inert' in quizRoot) {
        quizRoot.inert = true;
    }
    examBuildWatermark();

    var honorCheckbox = document.getElementById('exam-honor-checkbox');
    var examStartBtn = document.getElementById('exam-start-btn');
    if (honorCheckbox && examStartBtn) {
        honorCheckbox.addEventListener('change', function () {
            examStartBtn.disabled = !honorCheckbox.checked;
        });
    }

    if (examStartBtn) {
        examStartBtn.addEventListener('click', function () {
            if (honorCheckbox && !honorCheckbox.checked) return;
            examStarted = true;
            examLastStrikeAt = Date.now(); // grace period for the fullscreen transition
            document.body.classList.add('exam-mode');
            if (quizRoot && 'inert' in quizRoot) {
                quizRoot.inert = false;
            }
            examOverlay.style.display = 'none';
            examUpdatePill();
            examRequestFullscreen().then(function (ok) {
                if (!ok) {
                    examLogEvent('fullscreen_denied', {});
                }
            });
            examLogEvent('honor_accepted', {});
            examLogEvent('exam_started', {}).then(function (res) {
                // Resumed session already at strike limit: enforce now.
                if (res && typeof res.strike_count === 'number') {
                    serverStrikeCount = res.strike_count;
                    examUpdatePill();
                    if (serverStrikeCount >= EXAM_MAX_STRIKES && !examDone) {
                        examDone = true;
                        alert('Exam mode: 3 strikes were already recorded for this attempt. Your quiz has been auto-submitted.');
                        doSubmit(true);
                    }
                }
            });
        });
    }

    var examResumeBtn = document.getElementById('exam-resume-btn');
    if (examResumeBtn) {
        examResumeBtn.addEventListener('click', function () {
            examWarning.hidden = true;
            if (!examInFullscreen()) {
                examRequestFullscreen();
            }
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            examStrike('You switched away from the quiz tab or minimized the window.', 'strike_tab_hidden');
        }
    });

    window.addEventListener('blur', function () {
        examStrike('The quiz window lost focus. Stay in the exam window while answering.', 'strike_blur');
    });

    document.addEventListener('fullscreenchange', function () {
        if (examStarted && !examDone && !examInFullscreen()) {
            examStrike('You exited fullscreen mode.', 'strike_fullscreen_exit');
        }
    });
    document.addEventListener('webkitfullscreenchange', function () {
        if (examStarted && !examDone && !examInFullscreen()) {
            examStrike('You exited fullscreen mode.', 'strike_fullscreen_exit');
        }
    });

    if (quizRoot) {
        quizRoot.addEventListener('contextmenu', function (event) {
            if (examStarted) event.preventDefault();
        });
        quizRoot.addEventListener('selectstart', function (event) {
            if (examStarted) event.preventDefault();
        });
        quizRoot.addEventListener('dragstart', function (event) {
            if (examStarted) event.preventDefault();
        });
        ['copy', 'cut'].forEach(function (eventName) {
            quizRoot.addEventListener(eventName, function (event) {
                if (!examStarted) return;
                event.preventDefault();
                examStrike('Copying quiz content is disabled during the exam.', 'strike_copy_attempt');
            });
        });
    }

    document.addEventListener('keydown', function (event) {
        if (!examStarted || examDone) return;
        var key = (event.key || '').toLowerCase();
        if ((event.ctrlKey || event.metaKey) && (key === 'c' || key === 'x')) {
            event.preventDefault();
            examStrike('Copying quiz content is disabled during the exam.', 'strike_copy_attempt');
        }
    });

    var examConfirmBtn = document.getElementById('confirm-submit');
    if (examConfirmBtn) {
        examConfirmBtn.addEventListener('click', function () { examDone = true; });
    }

    // ── Initial load: navigator state + first question ───────────────────────
    fetchStatus().then(function () {
        return fetchQuestion(0);
    }).then(function (data) {
        renderQuestion(data);
    }).catch(function (error) {
        var stage = document.getElementById('question-stage');
        if (stage) stage.textContent = error.message || 'Unable to load the quiz.';
    });
})();
</script>

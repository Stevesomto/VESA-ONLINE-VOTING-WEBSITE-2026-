<?php
require __DIR__ . '/includes/bootstrap.php';

$s = state();
page_start('How to Vote', ['active' => 'help']);
?>
<header class="page-hero" data-reveal="up">
    <span class="eyebrow eyebrow--dark" data-intro><?= icon('info') ?>Student guide</span>
    <h1 data-intro>How to Vote</h1>
    <p data-intro>Everything you need for the <?= e(ELECTION_TITLE) ?>, from registering to seeing the results.</p>
</header>

<div class="doc page--narrow">
    <section class="doc-section" data-reveal="up">
        <h2><?= icon('calendar') ?>Key dates</h2>
        <div class="timeline-mini">
            <div><b>Registration opens</b><span><?= e(fmt_dt($s['reg_start'])) ?></span></div>
            <div><b>Registration closes</b><span><?= e(fmt_dt($s['reg_end'])) ?></span></div>
            <div><b>Voting opens</b><span><?= e(fmt_dt($s['voting_start'])) ?></span></div>
            <div><b>Voting closes</b><span><?= e(fmt_dt($s['voting_end'])) ?></span></div>
        </div>
        <p class="hint">Times are Nigerian time (WAT). "Not set" means the committee has not announced it yet.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('plus') ?>1. Register (once)</h2>
        <ol>
            <li>Open <a href="register.php">Register</a> while registration is open.</li>
            <li>Type your name with at least your <strong>surname and your first or middle name spelt as on the class list</strong>, your matric number (e.g. 2024/123456), then choose your department and level. Not sure which level? See <strong>"Which level should I choose?"</strong> under Common questions below.</li>
            <li>Use <strong>your own email address</strong> that you can open on your phone. Temporary or disposable emails are refused.</li>
            <li>Create a password of at least 10 characters with letters and numbers. Keep it private.</li>
            <li>Enter the 6-digit code we email you. You will see <strong>"Registered as: your name"</strong>. If that is not your name, tell the committee immediately.</li>
        </ol>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('list') ?>2. Check the verification list</h2>
        <p>When registration closes, the <a href="verification.php">Verification List</a> shows every matric number with a hidden email (for example <code>s***n@gmail.com</code>). Find yours. If someone else registered with your matric number, or the email is not yours, report it to the committee <strong>before voting starts</strong>.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('vote') ?>3. Vote (once)</h2>
        <ol>
            <li><a href="index.php">Log in</a> with your matric number and password<?= VOTER_LOGIN_OTP ? ', then enter the 6-digit code from your email' : '' ?>.<?= VOTER_LOGIN_OTP ? '' : ' Keep your password private: anyone who knows it could vote for you.' ?></li>
            <li>Choose a candidate in <strong>every</strong> position. You cannot skip any position.</li>
            <li>If a position has only one candidate, choose <strong>Yes</strong> or <strong>No</strong> for that candidate.</li>
            <li>Press <strong>Review &amp; Preview Vote</strong>, check every choice, then <strong>Confirm and Submit</strong>. After that your vote is final.</li>
            <li>You will see "Vote Submitted!" with the time your vote was collated. If you log in again later, the site confirms that you have voted. Nobody can see whom you voted for.</li>
        </ol>
    </section>

    <section class="doc-section faq" data-reveal="up">
        <h2><?= icon('info') ?>Common questions</h2>
        <details><summary>Which level should I choose?</summary>
            <p>Choose your level for the <strong>session that just ended</strong>, using the year in your matric number:</p>
            <ul>
                <li>Matric number starting with <strong>2025/</strong> → <strong>100 Level</strong></li>
                <li>Matric number starting with <strong>2024/</strong> → <strong>200 Level</strong></li>
                <li>Matric number starting with <strong>2023/</strong> → <strong>300 Level</strong></li>
                <li>Matric number starting with <strong>2022/ or earlier</strong>, and your name is on the class list → <strong>400 Level</strong>. This includes students who have just finished 400 Level.</li>
            </ul>
            <p>Example: if your matric number is 2024/123456, choose 200 Level, even if you are now starting your next year.</p>
        </details>
        <details><summary>How should I type my name?</summary>
            <p>Look at how your name is written on the class list. Type your <strong>surname</strong> and at least your <strong>first or middle name</strong>, spelt exactly the same way. The order and capital letters do not matter.</p>
            <p>If the class list says <strong>OKAFOR CHIDERA GRACE</strong>:</p>
            <ul>
                <li>Accepted: "Okafor Chidera", "Okafor Grace", "Chidera Okafor", "OKAFOR CHIDERA GRACE"</li>
                <li>Not accepted: "Chidera Grace" (no surname), "Okafor" alone (only one name), "Okafo Chidera" (spelt differently)</li>
            </ul>
            <p>Do not use nicknames or names that are not on the class list. Your account will show your name exactly as it is written on the class list.</p>
        </details>
        <details><summary>My name on the class list is spelt wrongly, or I can't find my name.</summary><p>Only students on the class list can register. If your name is missing, or spelt differently from how you write it, first try the spelling used on the class list. If you are still unsure, check with your class representative or departmental office, or contact the electoral committee with your ID card before registration closes.</p></details>
        <details><summary>Which department should I choose?</summary><p>Choose your own programme (for example Computer and Robotics Education or Business Education). Choose it honestly: it is shown to the committee with your registration.</p></details>
        <details><summary>I didn't get the email code.</summary><p>Check your Spam or Promotions folder, wait a minute, then press "send a new code". You can request up to 3 codes per hour. Codes expire after 15 minutes.</p></details>
        <details><summary>The page restarted after I left to copy my code.</summary><p>This can happen on phones when you switch to your email app. Your code is still valid: go to the Register page, tap "Already received your code? Enter it here", then type the same email you used and the 6-digit code. Opening the site in Chrome or Safari, instead of inside WhatsApp or Instagram, also helps.</p></details>
        <details><summary>It says my details don't match the class list.</summary><p>Check your matric number first; it must be exactly right. Then make sure your surname and at least your first or middle name are spelt the way they are on the class list (the order does not matter). If it still fails, contact the committee with your ID card.</p></details>
        <details><summary>I forgot my password.</summary><p>Use <a href="forgot_password.php">Forgot Password</a> and enter your registered email. A code will be sent to that email.</p></details>
        <details><summary>I can no longer open the email I registered with.</summary><p>The website cannot change it for you. Go to the electoral committee in person with your ID; they verify you and update the email. Then use Forgot Password.</p></details>
        <details><summary>Someone registered with my matric number.</summary><p>Report it to the committee immediately with your ID card. They can release the registration so you can register yourself.</p></details>
        <details><summary>Is my vote secret?</summary><p>Yes. Ballots are stored with a random number and no name, matric number or time. Nobody, including the committee, can see whom you voted for.</p></details>
        <details><summary>Can I change my vote?</summary><p>No. Once you press Confirm and Submit your vote is final. You can still log in afterwards to see that you have voted.</p></details>
        <details><summary>Where can I see the results?</summary><p>On the <a href="view_results.php">Results</a> page when the committee makes them visible. Each candidate's votes are shown with the percentage in brackets.</p></details>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('users') ?>Need help?</h2>
        <p>Contact <?= e(COMMITTEE_CONTACT) ?>. Never share your password or email codes with anyone, including committee members. The committee will never ask for them.</p>
    </section>
</div>
<?php page_end(); ?>

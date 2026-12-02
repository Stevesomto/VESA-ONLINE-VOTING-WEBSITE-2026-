<?php
require __DIR__ . '/includes/bootstrap.php';

page_start('Privacy Notice', ['active' => '']);
?>
<header class="page-hero" data-reveal="up">
    <span class="eyebrow eyebrow--dark" data-intro><?= icon('shield') ?>Your data</span>
    <h1 data-intro>Privacy Notice</h1>
    <p data-intro>How the <?= e(ORG_SHORT) ?> Electoral Committee handles your personal data for the <?= e(ELECTION_TITLE) ?>, in line with the Nigeria Data Protection Act 2023.</p>
</header>

<div class="doc page--narrow">
    <section class="doc-section" data-reveal="up">
        <h2><?= icon('users') ?>Who is responsible</h2>
        <p>The <?= e(ORG_NAME) ?> (<?= e(ORG_SHORT) ?>) Electoral Committee, <?= e(UNIVERSITY) ?>, runs this election and decides how your data is used. Contact: <?= e(COMMITTEE_CONTACT) ?>.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('list') ?>What we collect</h2>
        <ul>
            <li><strong>From the class list</strong> (provided by the faculty): full name and matric number.</li>
            <li><strong>When you register</strong>: your email address, department, level and a password (stored only in scrambled, irreversible form).</li>
            <li><strong>For security</strong>: the time you register, log in and vote; your IP address, browser type and a random device identifier stored in a cookie; failed login attempts.</li>
            <li><strong>Your vote</strong>: stored as a secret ballot with a random number. It is <strong>never</strong> linked to your name, matric number, email, device or the time you voted. Nobody can see whom you voted for.</li>
        </ul>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('check') ?>Why we use it</h2>
        <ul>
            <li>To make sure only eligible VESA students vote, and each student votes only once.</li>
            <li>To send you one-time codes for registration<?= VOTER_LOGIN_OTP ? ', login' : '' ?> and password reset. We send no other emails; election notices appear on the home page.</li>
            <li>To detect and stop impersonation, multiple accounts and other electoral malpractice.</li>
            <li>To publish the verification list (matric number, name and a <em>masked</em> email such as <code>s***n@gmail.com</code>) so students can spot wrong registrations.</li>
        </ul>
        <p>We rely on your consent (given when you register) and on the committee's legitimate interest in running a fair election. Your data is never sold, used for advertising or shared outside the electoral committee, except where the law requires it.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('lock') ?>Who can see it and how it is protected</h2>
        <p>Only electoral committee members can sign in to the committee console. They can see registered students and whether each has voted, with emails partly hidden. The site uses encrypted connections (HTTPS), email verification, scrambled passwords, rate limits and a tamper-evident activity log.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('clock') ?>How long we keep it</h2>
        <p>Voter accounts, the class list and security records are deleted within 60 days after the final results are certified, unless a dispute about the election is still open. The anonymous vote counts and the certified results are kept as the official record of the election.</p>
    </section>

    <section class="doc-section" data-reveal="up">
        <h2><?= icon('shield') ?>Your rights</h2>
        <p>You can ask the committee to see the data held about you, correct it, or delete your registration before you vote. You can withdraw consent by not registering, or by asking the committee to remove your registration before voting. If you are unhappy with how your data is handled, you can complain to the Nigeria Data Protection Commission (NDPC).</p>
    </section>

    <div class="text-center" data-reveal="up"><a class="btn btn-ghost" href="index.php"><?= icon('arrow-left') ?>Back to Home</a></div>
</div>
<?php page_end(); ?>

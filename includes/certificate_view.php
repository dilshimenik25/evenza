<?php // The certificate design. Needs $c (certificate row) and $holder (printed name). ?>
<div class="cert">
    <div class="cert-inner">
        <img src="assets/images/logo.png" class="logo-mark" alt="EvenzA">
        <div class="cert-brand">EVENZA · EVENT &amp; ATTENDANCE</div>
        <h1 class="cert-title">Certificate of Participation</h1>
        <div class="cert-orn"><i class="bi bi-stars"></i></div>
        <p class="cert-small">This certificate is proudly presented to</p>
        <div class="cert-name"><?= e($holder) ?></div>
        <p class="cert-text mt-2">for attending and actively participating in</p>
        <div class="cert-event"><?= e($c['title']) ?></div>
        <p class="cert-text">held on <b><?= e(ev_dates($c)) ?></b> at <b><?= e($c['venue']) ?></b></p>
        <div class="cert-foot">
            <div class="cert-sign">
                <div class="cert-signature"><?= e(CERT_SIGNER_NAME) ?></div>
                <div class="cert-line"></div>
                <b><?= e(CERT_SIGNER_NAME) ?></b>
                <span><?= e(CERT_SIGNER_TITLE) ?></span>
            </div>
            <div class="cert-seal">
                <i class="bi bi-award-fill"></i>OFFICIAL
                <br>
                SEAL
            </div>
            <div class="cert-sign">
                <div class="cert-signature" style="transform:rotate(-1deg)">
                    <?= e(date('j M Y', strtotime($c['certificate_issued_at']))) ?>
                </div>
                <div class="cert-line"></div>
                <b>Date of issue</b>
                <span>Certificate ID <span class="code"><?= e($c['ticket_code']) ?></span></span>
                <span>
                    E-signature
                    <span class="code"><?= e(cert_sig($c['ticket_code'], $c['certificate_issued_at'])) ?></span>
                </span>
            </div>
        </div>
    </div>
</div>

<?php
require_once dirname(__DIR__) . '/config/config.php';
$pageTitle = 'Terms';
include INCLUDES_PATH . '/header.php';
$contact = htmlspecialchars((string) CONTACT_EMAIL);
?>
<div class="card">
    <h1>Terms of use</h1>
    <p>These terms are for an organisation using Digital ID and for the people it gives logins to. <?php if (DEMO_MODE): ?>This public demonstration is free to look at and uses invented people only: never enter anything real in it. It can be reset or changed at any time.<?php else: ?>They sit beside the written agreement made with the organisation before real use, and where the two differ, the agreement applies.<?php endif; ?></p>

    <h2>What Digital ID is</h2>
    <p>A way for an organisation to give each member of staff a digital identity card, and for someone to check that a card is genuine. It shows who the organisation says a person is. It does not check a person's identity itself, their right to work, their registration or their training, and it is not a substitute for the organisation's own checks. A person who needs to be certain of someone should also use the means they would normally use.</p>

    <h2>The organisation's responsibilities</h2>
    <ul>
        <li>The organisation decides who is given a card and a login, keeps what it enters accurate, and removes or ends access for people who leave. (When it joins Digital ID to Care Core, a leaver is cut off from there.)</li>
        <li>The organisation is the data controller for what it enters. It must have a lawful basis for the photographs and records it keeps, and must tell its staff what is held. The privacy page says exactly what the software holds.</li>
        <li>Each person keeps their own login secure and tells the organisation if a phone is lost, so that a card can be changed.</li>
    </ul>

    <h2>Acceptable use</h2>
    <p>Use it for the staff of your organisation only. Do not try to get into another organisation's records, collect staff details by repeated lookups, or interfere with the service. Do not upload anything that is not a photograph of the member of staff, or your organisation's logo.</p>

    <h2>Availability and changes</h2>
    <p>We aim to keep the service running but do not promise it will always be available, and an organisation should not rely on it as the only way to prove who someone is. The service may change; we will say before a change that affects how it works for an organisation using it for real. Backups are made as the Security page describes.</p>

    <h2>Ending</h2>
    <p>An organisation can stop at any time. Before it does, it can take everything held for it, with photographs, in one file, and ask us to delete it from the service. We can end access for an organisation that breaks these terms, and will say why.</p>

    <h2>Liability</h2>
    <p>Nothing here limits a legal right that cannot be limited. Beyond that, the terms of the written agreement apply. We are not responsible for a decision made by relying on a card, which shows only what the organisation entered.</p>

    <h2>Contact</h2>
    <p><a href="mailto:<?php echo $contact; ?>"><?php echo $contact; ?></a></p>
</div>
<?php include INCLUDES_PATH . '/footer.php'; ?>

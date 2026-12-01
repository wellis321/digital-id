<?php
require_once dirname(__DIR__) . '/config/config.php';
$pageTitle = 'Privacy';
include INCLUDES_PATH . '/header.php';
$contact = htmlspecialchars((string) CONTACT_EMAIL);
?>
<div class="card">
    <h1>Privacy: how Digital ID handles information</h1>
    <p>Digital ID is a product in the Find Care Scotland suite. This page says what the software holds and does, so that an organisation can judge it. An organisation that uses it is the data controller for what it enters, and we act for it under an agreement made before real use. <?php if (DEMO_MODE): ?>This public demonstration uses invented people and invented records only: never enter anything real in it.<?php endif; ?></p>

    <h2>What is held</h2>
    <ul>
        <li><strong>Staff:</strong> name, work email, job title, employee reference, the team or unit they belong to, and their photograph. Where the organisation joins Digital ID to Care Core, these are read from Care Core (and the training records Care Core holds are shown on a person's own card page, never on the public check). Nothing about the people your service supports.</li>
        <li><strong>Photographs, signatures and logos:</strong> a photograph a member of staff uploads waits for an administrator to approve it before it is shown on their card. Every picture is saved again by the server when it is uploaded, which removes hidden details such as where and when it was taken. Pictures are never public: they are shown only to signed-in people in the same organisation, or for a few minutes through a link made when a card is checked.</li>
        <li><strong>Cards:</strong> each card has a secret inside its QR code and tap code. Anyone who holds the secret can show the card, so it is changed when asked and stops working after a time.</li>
        <li><strong>Checks:</strong> each time a card is checked, the time, how (visual, QR or tap), the result, and the network address and browser of the device that made the check. Whoever checks does not need an account.</li>
        <li><strong>Logins:</strong> name, work email, role, whether the login is active, a one-way scrambled form of any password, the setup secret for two-step sign-in (sealed), scrambled forms of recovery codes, and when each person last signed in. For each emailed sign-in link: a scrambled form of the link, when it was asked for, and the network address it was asked from.</li>
        <li><strong>Check-in sessions (off unless the organisation asks for them):</strong> for a fire drill or meeting, who checked in, when, how, the name of the place, and, only if the device offers it and the person agrees, the device's position and browser.</li>
        <li><strong>Microsoft 365 (off unless the organisation asks for it):</strong> the sign-in link with Microsoft and a technical log of what was synchronised.</li>
    </ul>

    <h2>What is not held</h2>
    <p>No advertising or analytics tools, no tracking, and no third-party scripts. No record is kept of which pages you look at. Fonts and images are served from this site.</p>

    <h2>To keep out guessing</h2>
    <p>For the checks that guard against guessing (sign-in, public card checks), the server keeps a scrambled form of the network address and a count, in a temporary file, which is cleared when the time window ends. The company hosting the service also keeps its ordinary server logs of requests.</p>

    <h2>Cookies</h2>
    <p>One cookie, <code>PHPSESSID</code>. It keeps you signed in and holds the security code for forms. It holds no name, and your browser removes it when you close it. There are no advertising, tracking or analytics cookies. Someone checking a card, without signing in, is given the same cookie to protect the form they use.</p>

    <h2>Who sees it</h2>
    <p>Only signed-in people in the same organisation. A member of staff sees their own card. An organisation administrator sees the organisation's staff and the history of checks. Nothing is shared between organisations. A card that is checked shows only the person's name, reference, organisation, approved photograph and how it was checked, to whoever holds the card's QR code or tap code, or types the organisation's name and the person's reference (which is slowed down so that a list of staff cannot be gathered). Email is sent only for sign-in: a link someone asks for, or an invitation to a new member of staff.</p>

    <h2>Care Core and other services</h2>
    <p>If the organisation joins Digital ID to Care Core, staff and teams are read from Care Core, and Care Core tells Digital ID when someone joins, changes or leaves, so a leaver's cards and logins stop working. "Sign in with Care Core" can be switched on. The connection is made by an administrator, and its keys are stored sealed and never shown again. Digital ID is told nothing else about a person. Microsoft Entra ID is used only where an organisation asks for it. Email is sent through the mail service we use for the whole suite; it sees the address and the message.</p>

    <h2>How long it is kept</h2>
    <p>Staff records stay while the person is employed. When Care Core, or an administrator, says someone has left, their cards and logins stop working at once; the record itself is kept until an administrator removes it. The history of checks is not deleted by the software. No retention period has been set yet: it must be agreed with an organisation and its data protection officer before real use. Backups hold everything, including photographs, and are kept as described on the Security page.</p>

    <h2>Your rights</h2>
    <p>Because the organisation decides what is held, ask them first. You can also email <a href="mailto:<?php echo $contact; ?>"><?php echo $contact; ?></a>, and we will pass your request on or deal with it. An organisation can take everything held for it in one file, with its photographs, at any time.</p>

</div>
<?php include INCLUDES_PATH . '/footer.php'; ?>

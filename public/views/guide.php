<?php defined( 'ABSPATH' ) || exit;
/**
 * GMA Buddy System — Member Guide
 * Rendered by [gma_buddy_guide] shortcode.
 * Version: 2.2.6
 */

$become_url   = get_permalink( get_option( 'gma_page_become' ) );
$request_url    = get_permalink( get_option( 'gma_page_request' ) );
$status_url     = get_permalink( get_option( 'gma_page_status' ) );
$stop_url    = get_permalink( get_option( 'gma_page_stop' ) );
?>
<div class="gma-guide">
<style>
.gma-guide { max-width:820px; font-family:Arial,sans-serif; color:#1a1a1a; line-height:1.7 }
.gma-guide h2 { color:#1a5276; font-size:1.35em; border-bottom:3px solid #2e7d32; padding-bottom:6px; margin:2em 0 .6em }
.gma-guide h3 { color:#2e7d32; font-size:1.1em; margin:1.5em 0 .4em }
.gma-guide p  { margin:.5em 0 }
.gma-guide ul { margin:.4em 0 .8em 1.4em; padding:0 }
.gma-guide li { margin:.35em 0 }
.gma-guide .gma-guide-intro { background:#f1f8e9; border-left:4px solid #558b2f; padding:14px 18px; border-radius:0 6px 6px 0; margin-bottom:1.8em }
.gma-guide-table { width:100%; border-collapse:collapse; margin:.6em 0 1.2em; font-size:.93em }
.gma-guide-table th { background:#2e7d32; color:#fff; padding:9px 12px; text-align:left; font-weight:600 }
.gma-guide-table td { padding:9px 12px; border-bottom:1px solid #dde; vertical-align:top }
.gma-guide-table tr:last-child td { border-bottom:none }
.gma-guide-table tr:nth-child(even) td { background:#f9fbe7 }
.gma-guide-step { display:flex; align-items:flex-start; margin:.6em 0 }
.gma-guide-step-num { display:inline-block; background:#2e7d32; color:#fff; border-radius:50%; width:26px; height:26px; line-height:26px; text-align:center; font-weight:700; font-size:.9em; flex-shrink:0; margin-right:10px; margin-top:2px }
.gma-guide-step-body { flex:1 }
.gma-guide-note { background:#f9fbe7; border:1px solid #c5e1a5; border-radius:6px; padding:12px 16px; margin:.5em 0; font-size:.92em }
.gma-guide-warn { background:#fffde7; border:1px solid #fff176; border-radius:6px; padding:12px 16px; margin:.5em 0; font-size:.92em }
.gma-guide a { color:#2e7d32; font-weight:600 }
</style>

<div class="gma-guide-intro">
    <strong>GMA Buddy System</strong> — Helping new arrivals settle in, guided by those who have done it before.<br>
    This guide explains how to use the system whether you are a Newbie looking for help or a Buddy volunteering to give it.
</div>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>Who is involved?</h2>

<table class="gma-guide-table">
    <thead><tr><th style="width:120px">Role</th><th>Who they are</th></tr></thead>
    <tbody>
        <tr>
            <td><strong>Newbie</strong></td>
            <td>A GMA member who has recently joined a university abroad or moved to a new country, or is about to do so, and would like help settling in.</td>
        </tr>
        <tr>
            <td><strong>Buddy</strong></td>
            <td>A GMA member who already studies in that university, or lives in the same city, and volunteers their time to help. Buddies are unpaid and can help up to 3 Newbies at a time.</td>
        </tr>
    </tbody>
</table>

<div class="gma-guide-note">
    &#9432; <strong>One user, two roles.</strong>
    You can be a Buddy for others in your city while also being matched with your own Buddy elsewhere.
    Both roles appear simultaneously on your Status page.
</div>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>For Newbies — how to find a Buddy</h2>

<h3>Step 1 — Submit your details and find a Buddy</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">1</span>
    <div class="gma-guide-step-body">
        Visit <a href="<?php echo esc_url( $request_url ); ?>">Request a Buddy</a> and fill in your destination city, country, arrival date, and university details.
        Tick the acknowledgement checkbox and click <em>Show available buddies</em>.<br><br>
        <strong>Returning to this page?</strong> What you see depends on your current state:
        <ul style="margin:.4em 0 .4em 1.2em">
            <li><strong>No active request</strong> (first time, or after withdrawal): the form is shown pre-filled with your last details — update anything that has changed.</li>
            <li><strong>Pending request</strong> (no buddy selected yet): your saved details are shown as a read-only summary. Click <em>Find available buddies</em> to search, or go to <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to update your details or withdraw.</li>
            <li><strong>Awaiting buddy response</strong>: your saved details are shown as a read-only summary. You cannot search until the buddy responds. Go to <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to withdraw and start over.</li>
        </ul>
    </div>
</div>

<h3>Step 2 — Select a Buddy (or save without one)</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">2</span>
    <div class="gma-guide-step-body">
        If Buddies are available in your city, their cards are shown — select one and send your request.
        They are notified by email and the request appears on their Status page.<br><br>
        If no Buddies are available yet, or none match your needs, you can save your request without selecting one.
        The GMA team will assist, and you will be notified when a Buddy becomes available.
    </div>
</div>

<div class="gma-guide-note">
    <strong>Only one request at a time.</strong>
    You can only have one open request at a time.
    While waiting for a Buddy to respond, you cannot change your details or switch to a different Buddy —
    go to <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to withdraw first, then re-submit.<br><br>
    The <em>Save my request without selecting a buddy</em> option on Step 2 is only shown when you do not already
    have a pending request. If you already have one saved, use the <em>Find available buddies</em> button instead.
</div>

<h3>Step 3 — Wait for acceptance</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">3</span>
    <div class="gma-guide-step-body">
        The Buddy will accept or decline from their Status page or via the email link.
        You will receive an email notification either way.
        If they decline, return to <a href="<?php echo esc_url( $request_url ); ?>">Request a Buddy</a> to choose another.
    </div>
</div>

<h3>Step 4 — You are matched!</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">4</span>
    <div class="gma-guide-step-body">
        Once accepted, both of you receive each other's full contact details by email.
        Your Buddy's details are also visible on your <a href="<?php echo esc_url( $status_url ); ?>">My Buddy Status</a> page.
        Use the Status page to accept or decline any future offers — not the Request page.
    </div>
</div>

<h3>When you no longer need help</h3>
<p>
    Visit <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to release your buddy or withdraw a pending request.
    Your Buddy will be notified by email. You can re-request at any time.
</p>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>For Buddies — how to help a Newbie</h2>

<h3>Step 1 — Set up your profile</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">1</span>
    <div class="gma-guide-step-body">
        Visit <a href="<?php echo esc_url( $become_url ); ?>">Become a Buddy</a> and enter your city, country, mobile number, and university details.
        Select the areas you can help with and optionally add a short bio.
        Tick the acknowledgement checkbox — you are volunteering freely and can pause or withdraw at any time.
        <strong>Note: you can help up to 3 Newbies at a time.</strong><br><br>
        <strong>Returning to this page?</strong> What you see depends on your current state:
        <ul style="margin:.4em 0 .4em 1.2em">
            <li><strong>Slots available:</strong> your profile is shown as a read-only summary. Click <em>Find available newbies in [city]</em> to search and offer your help. Use the Pause button to temporarily pause your availability.</li>
            <li><strong>At full capacity (3/3):</strong> your profile is shown as a read-only summary, no search available. Release a newbie from <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to free a slot.</li>
            <li><strong>Paused:</strong> your profile is shown as a read-only summary. Use the Resume button before searching for newbies.</li>
        </ul>
        To update your profile details in any of these states, you must first release all your newbies from the <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> page.
    </div>
</div>

<h3>Step 2 — Offer your help or respond to a request</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">2</span>
    <div class="gma-guide-step-body">
        After setting up your profile, visit your <a href="<?php echo esc_url( $status_url ); ?>">My Buddy Status</a> page.
        If there are unmatched Newbies in your city, their cards appear there.
        You can proactively offer to help one — they are notified by email and on their Status page.
        If a Newbie has already sent you a request, it also appears prominently on your Status page with Accept and Decline buttons.
    </div>
</div>

<div class="gma-guide-note">
    You can have one pending offer at a time. Newbies you have already offered to appear greyed out.
    You can offer to a different Newbie while waiting — whoever accepts first is assigned.
</div>

<h3>Step 3 — Accept or decline</h3>
<div class="gma-guide-step">
    <span class="gma-guide-step-num">3</span>
    <div class="gma-guide-step-body">
        Accept or decline directly from your <a href="<?php echo esc_url( $status_url ); ?>">Status page</a>, or via the link in your notification email.
        Both work equally — the email is a convenience notification only.
        If you decline, you will be asked for an optional reason.
    </div>
</div>

<h3>Pausing your availability</h3>
<p>
    Life gets busy. You can pause your availability at any time from your
    <a href="<?php echo esc_url( $become_url ); ?>">Become a Buddy</a> page — use the Pause button there.
    When you pause, any current Newbies and any pending requests from Newbies awaiting your approval
    are returned to the waiting list. Your profile is kept intact; one click resumes when you are ready.
    While paused, searching for new Newbies is not available — resume first.
</p>

<h3>Stepping back permanently</h3>
<p>
    Visit <a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a> to leave the Buddy pool entirely.
    Any current Newbies will be notified. Your GMA account and membership are unaffected.
    You are always welcome to become a buddy again in the future.
</p>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>Your central hub — My Buddy Status</h2>

<p>The <a href="<?php echo esc_url( $status_url ); ?>">My Buddy Status</a> page is your response hub — it shows what is happening and lets you respond to actions others have taken. Log in and visit it to:</p>
<ul>
    <li>See your current match partner and their full contact details (name, email, mobile, university, city)</li>
    <li><strong>Accept or decline</strong> a Buddy request sent to you (Buddy role) — directly on the page, no email link needed</li>
    <li><strong>Accept or decline</strong> a Buddy offer made to you (Newbie role) — directly on the page</li>
    <li>See all unmatched Newbies in your city (Buddy view) and offer your help proactively</li>
    <li>See the status of your current request and clear links to the right pages for each action</li>
</ul>

<div class="gma-guide-note">
    &#128233; <strong>No email? No problem.</strong>
    Every pending request and offer always appears on your Status page — even if the notification email went to your spam folder.
    When you accept via the Status page the match is confirmed immediately.
</div>

<div class="gma-guide-warn">
    &#8505; <strong>Which page does what?</strong>
    <ul style="margin:.4em 0 0 1.2em">
        <li><strong>Request a Buddy</strong> — find and select a Buddy (or save a request for later matching)</li>
        <li><strong>Become a Buddy</strong> — set up or update your profile; pause or resume your availability</li>
        <li><strong>My Buddy Status</strong> — see what is happening; accept or decline incoming requests and offers</li>
        <li><strong>Stop Buddying</strong> — withdraw a request, release your Buddy, or stop being a Buddy</li>
    </ul>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>Quick reference — pages on the website</h2>

<table class="gma-guide-table">
    <thead><tr><th style="width:200px">Page</th><th>What it does</th></tr></thead>
    <tbody>
        <tr><td><a href="<?php echo esc_url( $request_url ); ?>">Request a Buddy</a></td>
            <td>Submit a new buddy request. Previous details are pre-filled for convenience.</td></tr>
        <tr><td><a href="<?php echo esc_url( $become_url ); ?>">Become a Buddy</a></td>
            <td>Set up or update your Buddy profile. Pause or resume your availability. The starting point for anyone who wants to volunteer as a Buddy.</td></tr>
        <tr><td><a href="<?php echo esc_url( $status_url ); ?>"><strong>My Buddy Status</strong></a></td>
            <td>Your response hub. Accept or decline requests/offers. See current match contact details. Buddies can offer to Newbies in their city. Clear links guide you to the right page for every other action.</td></tr>
        <tr><td><a href="<?php echo esc_url( $stop_url ); ?>">Stop Buddying</a></td>
            <td>Withdraw a pending request, release your current Buddy, or leave the Buddy pool entirely. Use this page whenever you want to end or exit something.</td></tr>
    </tbody>
</table>

<!-- ═══════════════════════════════════════════════════════════════════════ -->
<h2>Good to know</h2>

<ul>
    <li><strong>All volunteer.</strong> Buddies are unpaid. Please be respectful of their time and availability.</li>
    <li><strong>Privacy matters.</strong> Do not share information about your Buddy or Newbie with anyone without their consent. This is part of the acknowledgement you tick when signing up or requesting.</li>
    <li><strong>Flexible.</strong> Buddies can pause or withdraw at any time. If this happens you will be notified and the GMA team will help you find a new Buddy.</li>
    <li><strong>Admin assigns too.</strong> If no Buddy is immediately available, the GMA team can manually match you and will notify both parties.</li>
    <li><strong>Multiple matches possible.</strong> A Buddy can help up to 3 Newbies simultaneously. If all Buddies in your city are at capacity, your request is saved and the GMA team will assist.</li>
    <li><strong>Staying in touch.</strong> Once matched, how you communicate with your Buddy or Newbie is up to you — use the contact details shared by email and on your Status page.</li>
</ul>

<div class="gma-guide-warn">
    &#9888; <strong>Questions or problems?</strong>
    Contact the GMA support team at
    <a href="mailto:support@globalmentoringacademy.com">support@globalmentoringacademy.com</a>
</div>

</div><!-- .gma-guide -->

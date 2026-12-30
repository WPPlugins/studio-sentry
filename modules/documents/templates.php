<?php
/**
 * Studio Documents: the kinds of document and their starter wording (Studio Sentry 1.14.0).
 *
 * Starter wording is a starting point for the studio to change, not legal advice. Placeholders filled in when
 * the document is shown: {studio} {email} {phone} {address} {website}.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return [
    'tuition' => [
        'label' => 'Tuition and Fees',
        'help'  => 'Your prices as a table families can read at a glance, any one-time fees, and notes such as discounts and how to pay.',
        'title' => 'Tuition and Fees',
        'rows'  => [
            [ 'label' => '45 minutes a week', 'price' => '60', 'per' => 'month', 'note' => '' ],
            [ 'label' => '1 hour a week', 'price' => '75', 'per' => 'month', 'note' => '' ],
            [ 'label' => '1 hour 30 minutes a week', 'price' => '100', 'per' => 'month', 'note' => '' ],
            [ 'label' => '2 hours a week', 'price' => '120', 'per' => 'month', 'note' => '' ],
            [ 'label' => '3 hours a week or more', 'price' => '160', 'per' => 'month', 'note' => 'Any number of classes' ],
        ],
        'fees'  => [
            [ 'label' => 'Registration', 'price' => '35', 'per' => 'year', 'note' => 'Per family, each season' ],
            [ 'label' => 'Materials or uniform', 'price' => '45', 'per' => 'one time', 'note' => 'Per student' ],
            [ 'label' => 'Showcase or event fee', 'price' => '50', 'per' => 'one time', 'note' => 'Per family' ],
        ],
        'body'  => "<h3>Discounts</h3>\n<ul>\n<li>Second student in the same family: 10% off their tuition.</li>\n<li>Pay the whole season by September 30: 5% off.</li>\n</ul>\n<h3>How to pay</h3>\n<p>Tuition is due on the first of each month, from September to June. Payments received after the 10th have a \$10 late fee.</p>\n<p>Questions about tuition? Call {phone} or email {email}.</p>",
    ],
    'dress_code' => [
        'label' => 'Dress Code',
        'help'  => 'What students wear and bring to class, and hair and jewelry rules.',
        'title' => 'Dress Code',
        'body'  => "<p>Students dress for safety and comfort. Please label everything with your student's name.</p>
<h3>For class</h3>
<p>Comfortable clothes you can move in, and the shoes or equipment your teacher asks for.</p>
<h3>Everyone</h3>
<ul>
<li>Hair pulled back off the face.</li>
<li>No jewelry except small stud earrings.</li>
<li>No street shoes on the studio floors.</li>
</ul>",
    ],
    'policies' => [
        'label' => 'Studio Policies',
        'help'  => 'Attendance, make-up classes, payments, weather closures, pick-up and how you keep in touch.',
        'title' => 'Studio Policies',
        'body'  => "<h3>Attendance and make-up classes</h3>\n<p>Regular attendance matters, especially in the weeks before a performance or test. If your student misses a class, they may make it up in a class of the same level within 30 days. Please let us know ahead of time when you can.</p>\n<h3>Payments</h3>\n<p>Tuition is due on the first of each month. Accounts more than 30 days behind may not attend class until they are brought up to date.</p>\n<h3>Withdrawing</h3>\n<p>Please tell us in writing (email is fine) by the 20th of the month to stop the next month's tuition. Registration, uniform and materials fees are not refundable.</p>\n<h3>Weather and closures</h3>\n<p>If we have to close, we post it on our website and social media and email every family by 2:00 PM.</p>\n<h3>Drop-off and pick-up</h3>\n<p>Please bring students no more than 10 minutes before class and pick them up on time. Students under 10 must be picked up inside the studio.</p>\n<h3>Keeping in touch</h3>\n<p>We email important news. Make sure we have an address you read, and check your spam folder for messages from {email}.</p>",
    ],
    'conduct' => [
        'label' => 'Code of Conduct',
        'help'  => 'How students, families and staff treat each other at the studio and online.',
        'title' => 'Code of Conduct',
        'body'  => "<p>{studio} is a place where every student feels safe, welcome and encouraged. Everyone who takes part, including students, families, teachers and visitors, agrees to:</p>\n<ul>\n<li>Treat others with kindness and respect, in the studio and online.</li>\n<li>Follow teachers' instructions, especially about safety.</li>\n<li>Arrive on time, ready to take part.</li>\n<li>Keep phones away during class.</li>\n<li>Respect the studio, its equipment and other people's belongings.</li>\n<li>Raise concerns privately and calmly with the studio, never in front of students.</li>\n</ul>\n<p>Bullying, harassment or unsafe behavior is not accepted. The studio may end a student's or family's enrollment when this code is not followed.</p>",
    ],
    'release' => [
        'label'    => 'Release Form',
        'help'     => 'A form families read and accept: a photo release, medical authorization, liability waiver or anything else. You choose how they get it: a form to print, an online form, and/or a link they must tick at the end of registration.',
        'title'    => 'Photo and Video Release',
        'body'     => "<p>I give {studio} permission to take photographs and video of my student during classes, rehearsals, performances and studio events, and to use them on the studio's website, social media and printed materials. Students are never identified by their full name.</p>\n<p>I understand that I may withdraw this permission at any time by writing to {email}; it applies to new material from that date.</p>",
        'choices'  => [
            'photo'     => [ 'Photo and Video Release', "<p>I give {studio} permission to take photographs and video of my student during classes, rehearsals, performances and studio events, and to use them on the studio's website, social media and printed materials. Students are never identified by their full name.</p>\n<p>I understand that I may withdraw this permission at any time by writing to {email}; it applies to new material from that date.</p>" ],
            'medical'   => [ 'Medical Authorization', "<p>In an emergency, if I cannot be reached, I authorize {studio} staff to arrange emergency medical care for my student, including transport to the nearest hospital. I accept responsibility for the cost of that care.</p>\n<p>I will tell the studio in writing about any allergies, medical conditions or medicines that staff should know about.</p>" ],
            'liability' => [ 'Liability Waiver', "<p>I understand that physical activities carry a risk of injury. I confirm that my student is in good health and able to take part. I accept these risks and release {studio}, its owners and staff from liability for injuries that happen during normal participation, except where caused by gross negligence.</p>" ],
            'blank'     => [ 'New Form', '' ],
        ],
    ],
    'terms' => [
        'label' => 'Terms of Use',
        'help'  => 'The rules for using your website and its online forms.',
        'title' => 'Terms of Use',
        'body'  => "<p>These terms apply to {website}, run by {studio}. By using the website you agree to them.</p>\n<h3>Using the website</h3>\n<p>You may use the website to learn about our classes and to register. Please give accurate information in our forms; registrations made with false information may be cancelled.</p>\n<h3>Content</h3>\n<p>Text, photos and video on this website belong to {studio} or are used with permission. Please don't copy them without asking.</p>\n<h3>Availability</h3>\n<p>We work to keep class information current, but schedules, prices and availability can change. A place in a class is confirmed only when we confirm your registration.</p>\n<h3>Links</h3>\n<p>Links to other websites are provided for convenience; we are not responsible for their content.</p>\n<h3>Questions</h3>\n<p>Contact us at {email} or {phone}.</p>",
    ],
    'privacy' => [
        'label' => 'Privacy Policy',
        'help'  => 'What information you collect from families, why, and how you keep it.',
        'title' => 'Privacy Policy',
        'body'  => "<p>{studio} respects your privacy. This policy explains what we collect through {website} and how we use it.</p>\n<h3>What we collect</h3>\n<p>When you register, join a list, sign a form or contact us, we collect the details you enter: student and parent names, date of birth, contact details, school information and anything you tell us about health or physical limitations. We also keep the internet (IP) address a message or signed form was sent from, to prevent abuse and to record who agreed.</p>\n<h3>How we use it</h3>\n<p>Only to run your student's classes: placing them in the right class, contacting you, billing, emergencies and studio news. We never sell or rent your information.</p>\n<h3>Who sees it</h3>\n<p>Studio staff who need it, and the services that help us run the studio (for example our website host and email provider), only for that purpose.</p>\n<h3>How long we keep it</h3>\n<p>For as long as your student is enrolled and for a reasonable time afterwards for our records, unless you ask us to delete it.</p>\n<h3>Your choices</h3>\n<p>You can ask to see, correct or delete your information at any time by writing to {email}.</p>\n<h3>Cookies</h3>\n<p>See our Cookie Policy for how this website uses cookies.</p>",
    ],
    'cookie' => [
        'label' => 'Cookie Policy',
        'help'  => 'What cookies the website uses, plus the cookie notice visitors see and the analytics it controls.',
        'title' => 'Cookie Policy',
        'body'  => "<p>Cookies are small files a website stores in your browser.</p>\n<h3>Cookies we always use</h3>\n<p>A few cookies are needed for the website to work, for example to remember your answer to our cookie notice and to keep online forms secure.</p>\n<h3>Cookies you choose</h3>\n<p>If you choose Allow on our cookie notice, we use analytics to count visits and see which pages are useful. If you choose No thanks, they are not loaded.</p>\n<h3>Changing your mind</h3>\n<p>Use the Cookie settings link at the bottom of any page. If you choose No thanks after Allow, analytics stop at once and their cookies are deleted.</p>\n<p>Questions? Email {email}.</p>",
    ],
    'custom' => [
        'label' => 'Other Document',
        'help'  => 'Anything else families should be able to read: a handbook, performance or event information, a parent guide.',
        'title' => 'New Document',
        'body'  => '',
    ],
];

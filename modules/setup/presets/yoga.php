<?php
/**
 * Studio type preset: yoga studio (Studio Sentry 1.20.0). Starter content the studio edits afterwards.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return [
    'label'       => 'Yoga studio',
    'description' => 'Vinyasa, hatha, yin and gentle classes for adults, with kids and prenatal yoga.',

    'labels' => [
        'student'       => 'student',
        'students'      => 'students',
        'Student'       => 'Student',
        'Students'      => 'Students',
        'year'          => 'Studio Year',
        'show'          => 'Workshops',
        'show_page'     => 'Workshops & Retreats',
        'style'         => 'Style of yoga',
        'training'      => 'Previous Yoga Experience',
        'see_you_again' => "We're looking forward to seeing you on the mat again!",
        'in_class'      => 'on the mat',
    ],

    // Year-round, sold in terms: the season runs twelve months from the start date
    'season'   => [ 'start_month' => 1, 'start_day' => 5, 'rolling' => true, 'months' => 11, 'end_day' => 31 ],
    'settings' => [
        'default_capacity'    => 20,
        'max_classes_per_reg' => 4,
        'studio_hours'        => "Monday to Friday: 6:00 AM to 8:30 PM\nSaturday and Sunday: 8:00 AM to 1:00 PM",
    ],

    'palette' => 'lagoon',
    'fonts'   => [ 'heading' => 'lora', 'body' => 'inter' ],

    'location' => 'Main Room',
    'classes' => [
        [ 'title' => 'Sunrise Vinyasa', 'category' => 'Vinyasa', 'age_min' => 16, 'age_max' => null,
          'description' => 'A steady, breath-led flow to wake up body and mind before work. All levels, with options for beginners.',
          'sessions' => [ [ 1, '06:30', '07:30' ], [ 3, '06:30', '07:30' ], [ 5, '06:30', '07:30' ] ] ],
        [ 'title' => 'Hatha Basics', 'category' => 'Hatha', 'age_min' => 16, 'age_max' => null, 'capacity' => 16,
          'description' => 'New to yoga? Learn the foundational poses, alignment and breathing at an unhurried pace.',
          'sessions' => [ [ 2, '18:00', '19:00' ], [ 6, '09:00', '10:00' ] ] ],
        [ 'title' => 'Power Flow', 'category' => 'Vinyasa', 'age_min' => 16, 'age_max' => null,
          'description' => 'A strong, sweaty class with arm balances and inversions for students who already practise regularly.',
          'sessions' => [ [ 2, '12:00', '13:00' ], [ 4, '17:30', '18:30' ] ] ],
        [ 'title' => 'Yin & Restore', 'category' => 'Restorative', 'age_min' => 16, 'age_max' => null,
          'description' => 'Long, supported holds with bolsters and blankets to release deep tension. A calm end to the week.',
          'sessions' => [ [ 5, '19:00', '20:15' ], [ 0, '17:00', '18:15' ] ] ],
        [ 'title' => 'Gentle Yoga', 'category' => 'Gentle', 'age_min' => 50, 'age_max' => null, 'capacity' => 14,
          'description' => 'Slow movement, chair options and balance work for older adults and anyone easing back after injury.',
          'sessions' => [ [ 3, '10:00', '11:00' ] ] ],
        [ 'title' => 'Prenatal Yoga', 'category' => 'Prenatal', 'age_min' => 18, 'age_max' => null, 'capacity' => 12,
          'description' => 'Safe, supportive practice for every trimester, with breathing for labor and time to connect with other parents-to-be.',
          'sessions' => [ [ 4, '19:00', '20:00' ] ] ],
        [ 'title' => 'Kids Yoga', 'category' => 'Kids', 'age_min' => 5, 'age_max' => 11, 'capacity' => 12,
          'description' => 'Animal poses, games, stories and calm-down breathing for children.',
          'sessions' => [ [ 6, '10:30', '11:15' ] ] ],
    ],

    'instructors' => [
        [ 'name' => 'Sample Teacher', 'role' => 'Lead Teacher, E-RYT 500', 'experience' => "Has taught vinyasa and restorative yoga for twelve years and leads the studio's teacher training.\n\nReplace this with your own teachers in Studio Sentry › Instructors." ],
    ],

    'holidays' => [ 'thanksgiving_day', 'christmas', 'new_year', 'memorial_day', 'independence_day', 'labor_day' ],
    'events'   => [
        [ 'title' => 'Open House: Free Community Class', 'when' => 'first_saturday', 'start_time' => '10:00', 'end_time' => '11:30', 'description' => 'Bring a friend: a free all-levels class, studio tours and tea afterwards.' ],
        [ 'title' => 'Workshop: Arm Balances & Inversions', 'when' => 'quarter_1', 'start_time' => '13:00', 'end_time' => '15:30', 'description' => 'A two-and-a-half-hour workshop breaking down crow, side crow and headstand step by step.' ],
        [ 'title' => 'Restorative Sound Bath', 'when' => 'quarter_2', 'start_time' => '19:00', 'end_time' => '20:30', 'description' => 'Gentle restorative poses with live singing bowls.' ],
        [ 'title' => 'Weekend Retreat', 'when' => 'quarter_3', 'days' => 3, 'description' => 'Three days of practice, meditation and good food. Details and sign-up at the front desk.' ],
    ],

    'waiver_title' => 'Liability Waiver & Release',
    'waiver' => "I understand that yoga includes physical movement, stretching and balance that carry an inherent risk of injury. I confirm that I (or the student I am registering) am in good health and will tell the teacher about any injury, medical condition or pregnancy before class, and I understand that I should not do anything that causes pain. Teachers may offer hands-on adjustments; I can decline them at any time. Being fully aware of the risks, I release {studio}, its owners and teachers from any and all liability and assume the risks of taking part. I accept responsibility for paying for my classes and passes, and I have read and agree to the studio's policies, which are on our website, {website}. I give {studio} permission to include me in group photos and video used for promotion; I can withdraw this permission at any time by telling the studio.",

    'documents' => [
        'enable' => [ 'tuition', 'dress_code', 'policies', 'conduct', 'privacy', 'terms' ],
        'tuition' => [
            'title' => 'Class Passes & Memberships',
            'rows' => [
                [ 'label' => 'Drop-in class', 'price' => '22', 'per' => 'class', 'note' => '' ],
                [ 'label' => 'New student intro: 2 weeks unlimited', 'price' => '40', 'per' => 'one time', 'note' => 'First visit only' ],
                [ 'label' => '5-class pass', 'price' => '100', 'per' => 'one time', 'note' => 'Use within 2 months' ],
                [ 'label' => '10-class pass', 'price' => '180', 'per' => 'one time', 'note' => 'Use within 4 months' ],
                [ 'label' => 'Unlimited membership', 'price' => '129', 'per' => 'month', 'note' => '3-month minimum' ],
            ],
            'fees' => [
                [ 'label' => 'Mat rental', 'price' => '2', 'per' => 'class', 'note' => 'Free with a membership' ],
                [ 'label' => 'Workshops', 'price' => '45', 'per' => 'one time', 'note' => 'Members save 20%' ],
            ],
            'body' => "<h3>Discounts</h3>\n<ul>\n<li>Students, teachers, first responders and adults over 65: 15% off passes and memberships.</li>\n</ul>\n<h3>Freezing a membership</h3>\n<p>Memberships can be put on hold for up to two months a year for travel or injury. Just let us know.</p>\n<p>Questions? Call {phone} or email {email}.</p>",
        ],
        'dress_code' => [
            'title' => 'What to Wear & Bring',
            'body'  => "<p>Wear comfortable clothes you can move and stretch in. Yoga is done barefoot.</p>\n<h3>Bring</h3>\n<ul>\n<li>A yoga mat (or rent one at the front desk).</li>\n<li>A water bottle.</li>\n<li>A small towel for heated or power classes.</li>\n</ul>\n<h3>We provide</h3>\n<p>Blocks, straps, bolsters and blankets.</p>\n<h3>Before class</h3>\n<p>Try not to eat a large meal in the two hours before practice, and please arrive five to ten minutes early, especially for your first class.</p>",
        ],
        'policies' => [
            'body' => "<h3>Arriving and late entry</h3>\n<p>Doors open 15 minutes before class. To keep the room calm, we close the door when class starts and may not be able to let late arrivals in.</p>\n<h3>Booking and cancelling</h3>\n<p>Book your place online. Please cancel at least 4 hours before class so someone on the wait list can take your mat; late cancellations and no-shows use a class from your pass.</p>\n<h3>Passes and memberships</h3>\n<p>Passes are personal and cannot be shared. Memberships renew each month until you cancel in writing, at least 7 days before the renewal date.</p>\n<h3>Health</h3>\n<p>Tell your teacher before class about any injury, condition or pregnancy. Rest whenever you need to; nothing in class should hurt.</p>\n<h3>Phones and quiet</h3>\n<p>Please silence phones and keep conversation in the lobby.</p>\n<h3>Closures</h3>\n<p>If we have to close or change a class, we post it on our website and email everyone who booked.</p>",
        ],
        'conduct' => [
            'title' => 'Studio Etiquette',
            'body'  => "<p>{studio} is a calm, welcoming space for everyone. We ask every student to:</p>\n<ul>\n<li>Remove shoes at the door and keep the practice room quiet.</li>\n<li>Respect other students' space and practice; there is no competition on the mat.</li>\n<li>Wipe down and return props after class.</li>\n<li>Avoid strong perfumes and scented products.</li>\n<li>Treat teachers, staff and other students with kindness.</li>\n</ul>",
        ],
        'liability' => "<p>I understand that yoga includes physical movement that carries a risk of injury. I confirm that I am in good health, will tell my teacher about any injury, condition or pregnancy, and will rest whenever I need to. I accept these risks and release {studio}, its owners and teachers from liability for injuries that happen during normal participation, except where caused by gross negligence.</p>",
    ],

    'home' => [
        'mosaic_eyebrow' => 'Find Your Practice', 'mosaic_heading' => 'A Class for', 'mosaic_heading_bold' => 'Every Body',
        'mosaic_lead'    => 'Gentle, restorative, strong or brand new to yoga: there is a mat waiting for you.',
        'videos_eyebrow' => 'On the Mat', 'videos_heading' => 'Practice', 'videos_heading_bold' => 'With Us',
        'events_eyebrow' => 'Workshops & Events', 'events_heading' => 'Coming', 'events_heading_bold' => 'Up',
        'events_lead'    => 'Workshops, community classes and holiday hours. Add any of them to your calendar in one click.',
        'spots_eyebrow'  => 'Open Mats', 'spots_heading' => 'Classes With', 'spots_heading_bold' => 'Room for You',
        'spots_lead'     => 'These classes still have mats available.',
    ],
    'show_page' => [
        'eyebrow' => 'Go Deeper', 'h1' => 'Workshops &', 'h2' => 'Retreats', 'lead' => 'Time to explore your practice beyond the weekly class.',
        'body' => '<p>Several times a year we host longer workshops, sound baths and a weekend retreat. Dates are on our calendar; sign up at the front desk or by email.</p>',
        'gallery_heading' => 'From our community',
    ],
    'announcements' => [
        [ 'text' => 'New here?', 'highlight' => 'Two weeks unlimited for $40' ],
        [ 'text' => 'Free community class', 'highlight' => 'every first Saturday' ],
        [ 'text' => 'Classes for every level:', 'highlight' => 'beginners welcome' ],
    ],
    'tagline' => 'Yoga for every body, every level and every day of the week.',
    'about'   => "<p>{studio} is a welcoming yoga studio for every body and every level. Whether you are stepping onto a mat for the first time or deepening a practice of many years, our experienced teachers will meet you where you are.</p>\n<h3>Our classes</h3>\n<p>Vinyasa and power flow, hatha basics, yin and restorative, gentle yoga, prenatal and kids yoga, seven days a week.</p>\n<h3>Our space</h3>\n<p>A calm, light-filled room with everything you need: mats, blocks, bolsters and blankets.</p>",

    'demo' => [
        'studio_name' => 'Lotus Flow Yoga', 'studio_email' => 'hello@example.com', 'studio_phone' => '(555) 201-7720',
        'studio_address1' => '48 Elm Street', 'studio_city' => 'Springfield', 'studio_state' => 'CT', 'studio_zip' => '06101',
    ],
];

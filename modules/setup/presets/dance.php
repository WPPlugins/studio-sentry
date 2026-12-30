<?php
/**
 * Studio type preset: dance studio (Studio Sentry 1.20.0). Everything here is starter content the
 * studio edits afterwards. Read by Sentry_Studio_Type::preset( 'dance' ).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return [
    'label'       => 'Dance studio',
    'description' => 'Ballet, jazz, tap, hip hop and more, with a recital at the end of the season.',

    'labels' => [
        'student'       => 'dancer',
        'students'      => 'dancers',
        'Student'       => 'Dancer',
        'Students'      => 'Dancers',
        'year'          => 'Dance Year',
        'show'          => 'Recital',
        'show_page'     => 'Recital',
        'style'         => 'Type of dance',
        'training'      => 'Previous Dance Training',
        'see_you_again' => "We're looking forward to dancing with you again next season!",
        'in_class'      => 'in the studio',
    ],

    // Season: September to mid-June
    'season'   => [ 'start_month' => 9, 'start_day' => 8, 'months' => 9, 'end_day' => 15 ],
    'settings' => [
        'default_capacity'    => 14,
        'max_classes_per_reg' => 5,
        'studio_hours'        => "Monday to Thursday: 3:30 PM to 9:00 PM\nFriday: 3:30 PM to 7:00 PM\nSaturday: 9:00 AM to 2:00 PM",
    ],

    'palette' => 'rose',
    'fonts'   => [ 'heading' => 'playfair-display', 'body' => 'inter' ],

    'location' => 'Studio A',
    // day: 0 Sunday to 6 Saturday. age_max null = no upper limit.
    'classes' => [
        [ 'title' => 'Creative Movement', 'category' => 'Pre-Ballet', 'age_min' => 3, 'age_max' => 4, 'capacity' => 10,
          'description' => 'A playful first dance class: music, movement games and the very first ballet steps. Parents watch the last class of each month.',
          'sessions' => [ [ 1, '16:00', '16:45' ], [ 6, '09:00', '09:45' ] ] ],
        [ 'title' => 'Ballet 1', 'category' => 'Ballet', 'age_min' => 5, 'age_max' => 7,
          'description' => 'Ballet basics for young dancers: posture, positions, barre and simple combinations across the floor.',
          'sessions' => [ [ 1, '17:00', '18:00' ] ] ],
        [ 'title' => 'Ballet 2', 'category' => 'Ballet', 'age_min' => 8, 'age_max' => 11,
          'description' => 'Builds strength, turns and jumps on the foundations of Ballet 1. Two classes a week are recommended.',
          'sessions' => [ [ 2, '17:00', '18:15' ], [ 4, '17:00', '18:15' ] ] ],
        [ 'title' => 'Tap 1', 'category' => 'Tap', 'age_min' => 6, 'age_max' => 10,
          'description' => 'Rhythm, timing and classic tap steps, with a fun routine for the recital.',
          'sessions' => [ [ 3, '16:30', '17:30' ] ] ],
        [ 'title' => 'Jazz & Lyrical', 'category' => 'Jazz', 'age_min' => 8, 'age_max' => 12,
          'description' => 'High-energy jazz technique, leaps and turns, plus lyrical pieces that tell a story.',
          'sessions' => [ [ 2, '18:15', '19:30' ] ] ],
        [ 'title' => 'Teen Hip Hop', 'category' => 'Hip Hop', 'age_min' => 12, 'age_max' => 18, 'capacity' => 18,
          'description' => 'Grooves, isolations and choreography to current music. No experience needed.',
          'sessions' => [ [ 3, '18:30', '19:30' ] ] ],
        [ 'title' => 'Contemporary', 'category' => 'Contemporary', 'age_min' => 13, 'age_max' => 18,
          'description' => 'Floor work, release technique and improvisation for teens with some dance training.',
          'sessions' => [ [ 4, '18:30', '20:00' ] ] ],
        [ 'title' => 'Adult Ballet', 'category' => 'Adult', 'age_min' => 18, 'age_max' => null,
          'description' => 'A relaxed ballet class for adults, whether you are new to dance or coming back to it.',
          'sessions' => [ [ 1, '19:30', '20:45' ] ] ],
    ],

    'instructors' => [
        [ 'name' => 'Sample Teacher', 'role' => 'Artistic Director', 'experience' => "Trained in ballet and jazz and has taught children and teens for more than fifteen years.\n\nReplace this with your own teachers in Studio Sentry › Instructors." ],
    ],

    // Starter calendar. Holidays are worked out for the season's dates; 'when' rules are read by the add-on that makes the calendar (Studio Sentry Pro).
    'holidays' => [ 'labor_day', 'thanksgiving', 'winter_break', 'spring_break', 'memorial_day' ],
    'events'   => [
        [ 'title' => 'First Day of Classes', 'when' => 'season_start', 'description' => 'Classes start for the new dance year.' ],
        [ 'title' => 'Parent Observation Week', 'when' => 'before_winter', 'days' => 5, 'description' => 'Families are welcome to watch the last ten minutes of every class this week.' ],
        [ 'title' => 'Recital Dress Rehearsal', 'when' => 'show_rehearsal', 'start_time' => '16:00', 'end_time' => '20:00', 'description' => 'Every recital dancer takes part. Arrive in costume with hair and makeup done.' ],
        [ 'title' => 'Spring Recital', 'when' => 'show', 'start_time' => '14:00', 'end_time' => '17:00', 'description' => 'Our biggest day of the year, on a real stage. Tickets go on sale in April.' ],
    ],

    'waiver_title' => 'Acknowledgment & Release',
    'waiver' => "Registration is complete only after the first payment is received. I understand that dance and other physical activities carry an inherent risk of injury and, being fully aware of the risks, I consent to my child taking part in the classes, rehearsals and performances offered by {studio}. I confirm that my dancer is in good health and able to take part. I understand that teachers may need to make physical contact with dancers to correct position and for safety. I release {studio} from any and all liability and assume the risks of taking part. I accept responsibility for paying tuition, the registration fee and any costume or recital charges, and I have read and agree to the studio's policies, which are on our website, {website}. I give {studio} permission to photograph and video my child and to use that material for advertising, marketing and promotion.",

    // Studio Documents: wording per document (title, body, rows, fees). Documents listed in 'enable' are switched on and get a page.
    'documents' => [
        'enable' => [ 'tuition', 'dress_code', 'policies', 'conduct', 'privacy', 'terms' ],
        'tuition' => [
            'rows' => [
                [ 'label' => '45 minutes a week', 'price' => '60', 'per' => 'month', 'note' => 'Creative Movement' ],
                [ 'label' => '1 hour a week', 'price' => '75', 'per' => 'month', 'note' => '' ],
                [ 'label' => '1 hour 30 minutes a week', 'price' => '100', 'per' => 'month', 'note' => '' ],
                [ 'label' => '2 hours a week', 'price' => '120', 'per' => 'month', 'note' => '' ],
                [ 'label' => '3 hours a week or more', 'price' => '160', 'per' => 'month', 'note' => 'Any number of classes' ],
            ],
            'fees' => [
                [ 'label' => 'Registration', 'price' => '35', 'per' => 'year', 'note' => 'Per family, each season' ],
                [ 'label' => 'Recital costume', 'price' => '75', 'per' => 'one time', 'note' => 'Per class in the recital' ],
                [ 'label' => 'Recital fee', 'price' => '50', 'per' => 'one time', 'note' => 'Per family' ],
            ],
        ],
        'dress_code' => [ 'body' => "<p>Students dress for safety and so teachers can see their position. Please label everything with your student's name.</p>\n<h3>Ballet and Pre-Ballet</h3>\n<p>Leotard (any color for younger classes), pink tights, pink ballet shoes. Hair in a bun.</p>\n<h3>Tap</h3>\n<p>Leotard or fitted top, shorts or leggings, black tap shoes.</p>\n<h3>Jazz, Lyrical and Contemporary</h3>\n<p>Leotard or fitted top, leggings or dance shorts, tan jazz shoes (or bare feet, as the teacher asks).</p>\n<h3>Hip Hop</h3>\n<p>Comfortable clothes you can move in and clean sneakers worn only indoors.</p>\n<h3>Everyone</h3>\n<ul>\n<li>Hair pulled back off the face.</li>\n<li>No jewelry except small stud earrings.</li>\n<li>No street shoes on the studio floors.</li>\n</ul>" ],
        'policies'   => [ 'body' => "<h3>Attendance and make-up classes</h3>\n<p>Regular attendance matters, especially in the months before the recital. If your student misses a class, they may make it up in a class of the same style and level within 30 days. Please let us know ahead of time when you can.</p>\n<h3>Payments</h3>\n<p>Tuition is due on the first of each month. Accounts more than 30 days behind may not attend class until they are brought up to date.</p>\n<h3>Withdrawing</h3>\n<p>Please tell us in writing (email is fine) by the 20th of the month to stop the next month's tuition. Registration and costume fees are not refundable.</p>\n<h3>Weather and closures</h3>\n<p>If we have to close, we post it on our website and social media and email every family by 2:00 PM.</p>\n<h3>Drop-off and pick-up</h3>\n<p>Please bring students no more than 10 minutes before class and pick them up on time. Students under 10 must be picked up inside the studio.</p>\n<h3>Keeping in touch</h3>\n<p>We email important news. Make sure we have an address you read, and check your spam folder for messages from {email}.</p>" ],
        'liability' => "<p>I understand that dance and other physical activities carry a risk of injury. I confirm that my dancer is in good health and able to take part. I accept these risks and release {studio}, its owners and staff from liability for injuries that happen during normal participation, except where caused by gross negligence.</p>",
    ],

    // Homepage sections (Studio Sentry › Homepage)
    'home' => [
        'mosaic_eyebrow' => 'Studio Life', 'mosaic_heading' => 'A Class for', 'mosaic_heading_bold' => 'Every Dancer',
        'mosaic_lead'    => 'From first steps at three to company-level teens and adults coming back to the barre.',
        'videos_eyebrow' => 'Performances', 'videos_heading' => 'Watch Our Dancers', 'videos_heading_bold' => 'Shine',
        'events_eyebrow' => 'Events', 'events_heading' => 'Coming', 'events_heading_bold' => 'Up',
        'events_lead'    => 'Recitals, studio events and the days we are closed. Add any of them to your calendar in one click.',
        'spots_eyebrow'  => 'Class Openings', 'spots_heading' => 'Classes With', 'spots_heading_bold' => 'Room for You',
        'spots_lead'     => 'These classes still have places this dance year.',
    ],
    // Recital page (Studio Sentry › Recital)
    'show_page' => [
        'eyebrow' => 'The Big Show', 'h1' => 'Spring', 'h2' => 'Recital', 'lead' => 'Our biggest day of the year, on a real stage.',
        'body' => '<p>Every class performs a routine at our spring recital. Costume details, rehearsal times and ticket information are shared with families in the spring.</p>',
        'gallery_heading' => 'Moments from the stage',
    ],
    'announcements' => [
        [ 'text' => 'Registration is open', 'highlight' => 'for the new dance year' ],
        [ 'text' => 'New dancers welcome:', 'highlight' => 'ages 3 to adult' ],
        [ 'text' => 'Free trial class:', 'highlight' => 'call to schedule' ],
    ],
    'tagline' => 'Dance classes for every age and level, taught with care.',
    'about'   => "<p>{studio} is a dance studio where students of every age learn technique, confidence and a love of movement. Our teachers are trained professionals who keep classes small, encouraging and fun.</p>\n<h3>What we teach</h3>\n<p>Ballet, tap, jazz and lyrical, hip hop and contemporary, from Creative Movement for three-year-olds to classes for teens and adults.</p>\n<h3>Our recital</h3>\n<p>Every class performs at our spring recital, a chance for dancers to shine on a real stage.</p>",

    'demo' => [
        'studio_name' => 'Pirouette Dance Academy', 'studio_email' => 'hello@example.com', 'studio_phone' => '(555) 201-4410',
        'studio_address1' => '120 Main Street', 'studio_city' => 'Springfield', 'studio_state' => 'CT', 'studio_zip' => '06101',
    ],
];

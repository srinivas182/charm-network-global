<?php

/*
| One-tap notes an upline can send a downline member through the platform. {first} is the
| recipient's first name, {from} the sender's first name. Members can add a short line of their
| own. No income figures or earnings promises (FTC earnings-claim rules).
*/

return [
    'daily_limit' => 30,          // notes one member can send per day
    'per_recipient_hours' => 24,  // one note to the same member per this many hours
    'max_extra' => 280,           // characters a member can add

    'templates' => [
        'autoship_failed' => "Hi {first}, it's {from}. Your Books auto-ship payment didn't go through. You can update your card under Books & auto-ship so you stay active this cycle.",
        'near_dormant' => "Hi {first}, it's {from}. Your cycle ends soon and there's no Books purchase yet. Buy before it resets to stay active. Shout if I can help.",
        'dormant' => "Hi {first}, it's {from}. Your account is dormant, but your place in the team is kept until your restart date. A Books purchase before then brings you back.",
        'congrats' => "Congratulations, {first}! It's {from}. I saw your new badge in the team celebrations. Well done, and keep going!",
        'academy' => "Hi {first}, it's {from}. You're part-way through the Academy. The next lesson only takes a few minutes, and I'm happy to help if you have questions.",
        'welcome' => "Welcome to the team, {first}! It's {from}. Have a look at \"What to do next\" on your dashboard, and let me know if you have questions.",
    ],
];

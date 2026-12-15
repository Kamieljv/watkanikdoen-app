<?php

/*
|--------------------------------------------------------------------------
| Announcements Language Lines
|--------------------------------------------------------------------------
|
| The following language lines are used on blog pages and related
| strings.
|
*/

return [
    'title' => 'Acties',
    'sub_title' => 'Bekijk hieronder waarvoor jij je wil inzetten!',
    'category' => 'Categorie',
    'categories' => 'Categoriën',
    'by' => 'Door',
    'written_by' => 'Geschreven door ',
    'organized_by' => 'Georganiseerd door ',
    'about_organizer' => 'Over de organisator',
    'about_organizers' => 'Over de organisatoren',
    'details' => 'Details',
    'share' => 'Delen',
    'share_via' => 'Delen via',
    'copy_link' => 'Kopieer link',
    'description' => 'Beschrijving',
    'to_action_page' => 'Naar actiepagina',
    'last_edit' => 'Laatst bijgewerkt',
    'created_at' => 'Geplaatst op',
    'passed' => 'Let op: Deze actie heeft al plaatsgevonden.',
    'add_to_calendar' => 'Zet in je agenda (.ics)',
    'view_all_actions' => 'Bekijk alle acties',
    'next_dates' => 'Volgende data',
    'cancelled' => 'gaat niet door',

    // Recurring acties (App\Services\RecurrenceRule::describe() and the forms)
    'recurrence' => [
        'label' => 'Herhaling',
        'once' => 'Eenmalig',
        'daily' => 'Dagelijks',
        'weekly' => 'Wekelijks',
        'monthly' => 'Maandelijks',
        'interval' => 'Elke hoeveel dagen/weken/maanden',
        'on_weekdays' => 'Op',
        'monthly_by' => 'Op',
        'monthly_by_day' => 'Een dag van de maand (bijv. de 15e)',
        'monthly_by_weekday' => 'Een weekdag (bijv. de eerste zaterdag)',
        'month_day' => 'Dag van de maand',
        'month_day_help' => 'Maanden zonder deze dag worden overgeslagen (bijv. geen 31 april).',
        'week_of_month' => 'Week van de maand',
        'weekday' => 'Weekdag',
        'until' => 'tot en met :date',
        'until_label' => 'Herhalen tot en met',
        'until_help' => 'Leeg laten om zonder einddatum te herhalen.',
        'every_day' => '{1} Elke dag|[2,*] Elke :count dagen',
        'every_week_on' => '{1} Elke week op :days|[2,*] Elke :count weken op :days',
        'every_month_on_day' => '{1} Elke maand op de :day|[2,*] Elke :count maanden op de :day',
        'every_month_on_weekday' => '{1} Elke :week :day van de maand|[2,*] Elke :count maanden op de :week :day',
        'and' => 'en',
        'weekdays' => [
            'MO' => 'maandag',
            'TU' => 'dinsdag',
            'WE' => 'woensdag',
            'TH' => 'donderdag',
            'FR' => 'vrijdag',
            'SA' => 'zaterdag',
            'SU' => 'zondag',
        ],
        'weeks_of_month' => [
            '1' => 'eerste',
            '2' => 'tweede',
            '3' => 'derde',
            '4' => 'vierde',
            '-1' => 'laatste',
        ],
    ],
    'civdis_text' =>'Bij deze actie worden mogelijk regels overtreden. Geweldloosheid staat hierbij voorop. 
                    Lees de <a href="/welke-acties-plaatsen-we" class="link">toelichting over burgerlijke ongehoorzaamheid</a> voor meer informatie.',
];

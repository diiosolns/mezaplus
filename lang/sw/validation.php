<?php

/*
| Swahili validation messages for the rules used by MezaPlus. Rules not listed here fall
| back to English (APP_FALLBACK_LOCALE=en). Extend as new rules are introduced.
*/

return [
    'accepted' => 'Sehemu ya :attribute lazima ikubaliwe.',
    'boolean' => 'Sehemu ya :attribute lazima iwe ndiyo au hapana.',
    'confirmed' => 'Uthibitisho wa :attribute haulingani.',
    'current_password' => 'Nenosiri si sahihi.',
    'date' => 'Sehemu ya :attribute lazima iwe tarehe sahihi.',
    'email' => 'Sehemu ya :attribute lazima iwe barua pepe sahihi.',
    'enum' => 'Thamani iliyochaguliwa ya :attribute si sahihi.',
    'exists' => 'Thamani iliyochaguliwa ya :attribute si sahihi.',
    'in' => 'Thamani iliyochaguliwa ya :attribute si sahihi.',
    'integer' => 'Sehemu ya :attribute lazima iwe namba kamili.',
    'max' => [
        'array' => 'Sehemu ya :attribute isizidi vitu :max.',
        'file' => 'Faili la :attribute lisizidi kilobaiti :max.',
        'numeric' => 'Sehemu ya :attribute isizidi :max.',
        'string' => 'Sehemu ya :attribute isizidi herufi :max.',
    ],
    'min' => [
        'array' => 'Sehemu ya :attribute lazima iwe na angalau vitu :min.',
        'file' => 'Faili la :attribute lazima liwe angalau kilobaiti :min.',
        'numeric' => 'Sehemu ya :attribute lazima iwe angalau :min.',
        'string' => 'Sehemu ya :attribute lazima iwe na angalau herufi :min.',
    ],
    'numeric' => 'Sehemu ya :attribute lazima iwe namba.',
    'password' => [
        'letters' => 'Sehemu ya :attribute lazima iwe na angalau herufi moja.',
        'mixed' => 'Sehemu ya :attribute lazima iwe na angalau herufi kubwa moja na ndogo moja.',
        'numbers' => 'Sehemu ya :attribute lazima iwe na angalau namba moja.',
        'symbols' => 'Sehemu ya :attribute lazima iwe na angalau alama moja.',
        'uncompromised' => ':attribute uliyoweka imeonekana kwenye uvujaji wa data. Tafadhali chagua :attribute nyingine.',
    ],
    'regex' => 'Muundo wa :attribute si sahihi.',
    'required' => 'Sehemu ya :attribute inahitajika.',
    'string' => 'Sehemu ya :attribute lazima iwe maandishi.',
    'unique' => ':attribute hii tayari imetumika.',
    'url' => 'Sehemu ya :attribute lazima iwe kiungo sahihi.',

    'custom' => [],

    'attributes' => [
        'name' => 'jina',
        'email' => 'barua pepe',
        'phone' => 'namba ya simu',
        'password' => 'nenosiri',
        'current_password' => 'nenosiri la sasa',
        'business_name' => 'jina la biashara',
        'message' => 'ujumbe',
        'locale' => 'lugha',
        'theme' => 'mandhari',
    ],
];

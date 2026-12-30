<?php

/** Names and one-line explanations for the roles in App\Support\RoleCatalog. */
return [
    'super admin' => ['label' => 'Super admin', 'description' => 'Everything on the site, including users and permissions.'],
    'rsc' => ['label' => 'Regional Service Committee (RSC)', 'description' => 'Approves service body agendas and manages the calendar and meetings across the region.'],
    'Committees' => ['label' => 'Service committee', 'description' => 'Own committee page, reports and workgroups, plus calendar events and forms.'],
    'Workgroups' => ['label' => 'Workgroup', 'description' => 'Own workgroup page and its reports.'],
    'gsr' => ['label' => 'Group representative (GSR)', 'description' => 'Own group: details, meetings and literature requests.'],
    'ServiceBody' => ['label' => 'Area or forum servant', 'description' => 'Groups and literature requests of one service body. Agenda access depends on their position.'],
    'Lit User' => ['label' => 'Literature committee', 'description' => 'Literature stock, requests, slips and the monthly ledger.'],
    'Store Manager' => ['label' => 'Store manager', 'description' => 'The main store: stock, stocktaking, reports and slips.'],
    'Treasurer' => ['label' => 'Treasurer', 'description' => 'Literature requests and invoices of one service body.'],
    'Phoneline' => ['label' => 'Helpline', 'description' => 'Helpline calls and volunteers, and WhatsApp conversations.'],
    'Form Builder' => ['label' => 'Form builder', 'description' => 'Creates forms and reads their answers.'],
];

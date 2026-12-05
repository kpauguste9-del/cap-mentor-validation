<?php

return [
    // Attribution seulement après vérification effective de l’adresse.
    'emails' => array_values(array_filter(array_map(fn ($email) => strtolower(trim($email)), explode(',', env('CAP_ADMIN_EMAILS', ''))))),
];

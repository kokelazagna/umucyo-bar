<?php

/*
| D-142: the identity of the software itself, in one place. It is never the name of a bar: an organization's name comes
| from its own record (TenantContext, $shell['organization']). Not read from .env on purpose: APP_NAME also names the
| session cookie and the cache prefix, so changing it would sign everyone out.
*/
return [
    'name' => 'ServeGrid',
    'tagline' => 'Run Your Hospitality Business Smarter.',
    'company' => 'CodeBridge Academy',
    'endorsement' => 'A CodeBridge Academy Product',
    'category' => 'Hospitality Management Platform',
    'description' => 'ServeGrid is a multi-tenant hospitality management platform that helps bars, restaurants, cafés, lounges, hotels and other hospitality businesses manage their operations from one connected system.',
];

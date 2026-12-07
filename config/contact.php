<?php

/*
|--------------------------------------------------------------------------
| Contact
|--------------------------------------------------------------------------
|
| The public contact address of the project, shown on the "Information" page
| of the user panel. It lives in configuration rather than in the view because
| the value is environment specific, and because the view must not contain
| the address as a readable string: it is assembled in the browser to keep
| it away from email harvesters.
|
| The default is a development placeholder. Set CONTACT_EMAIL to the real
| public address in the environment of every deployment.
|
*/

return [

    'email' => env('CONTACT_EMAIL', 'info@awarded.loc'),

];

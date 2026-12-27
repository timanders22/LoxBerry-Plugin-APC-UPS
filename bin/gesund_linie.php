<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'APC-UPS NG',
    'bibliothek' => 'htmlauth/ap_lib.php',
    'lage' => 'ap_gesund_lage',
    'takt' => array('cron.05min'),
    'konfig' => array('apc_ups_ng.cfg' => '.backup.apc_ups_ng.cfg'),
);

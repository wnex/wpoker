<?php

$config = [
	'context' => [
		'ssl' => [
			'local_cert'  => 'ssl/cert.pem',
			'local_pk'    => 'ssl/privkey.pem',
			'verify_peer' => false,
		],
	],

	'transport' => 'ssl',
	'host' => env('APP_SOCKET', 'ws://localhost'),
	'port' => env('APP_SOCKET_PORT', '3000'),
	// порт, который слушает сам шлюз внутри сети (nginx проксирует на него)
	'bind_port' => env('WEBSOCKET_BIND_PORT', '3000'),
];

if (env('APP_ENV') === 'local' || filter_var(env('WEBSOCKET_TLS', 'false'), FILTER_VALIDATE_BOOLEAN) === false) {
	$config['context'] = [];
	$config['transport'] = 'tcp';
}

return $config;

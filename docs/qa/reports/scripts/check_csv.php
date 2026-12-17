<?php
$qa = require __DIR__.'/boot.php';
$u = App\Models\User::where('username', $argv[1])->sole();
$r = $qa->actingAs($u)->get($qa->url($argv[2]));
echo "status ", $r->getStatusCode(), " ", $r->headers->get('Content-Disposition'), "\n";
$body = $r->baseResponse instanceof Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : $r->getContent();
file_put_contents($argv[3], $body);
echo strlen($body), " bytes\n";

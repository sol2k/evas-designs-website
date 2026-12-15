<?php
/** RFC 9727 api-catalog: serves /.well-known/api-catalog (rewritten here)
 *  as application/linkset+json with the RFC 9727 profile and Link header. */
header('Content-Type: application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"');
header('Link: <https://evasdesigns.in/.well-known/api-catalog>; rel="api-catalog"');
header('Access-Control-Allow-Origin: *');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') { exit; }
readfile(__DIR__ . '/.well-known/api-catalog.json');

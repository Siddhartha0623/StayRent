<?php
$ch = curl_init('http://localhost:8000/');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$r = curl_exec($ch);
echo curl_error($ch) ?: substr($r, 0, 200);
curl_close($ch);

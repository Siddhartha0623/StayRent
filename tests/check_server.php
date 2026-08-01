<?php
$r = @file_get_contents('http://localhost:8000/');
echo $r !== false ? 'Server up' : 'Server down';

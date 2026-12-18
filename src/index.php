<?php
// The portal lives in index.html (it talks to api.php).
// This file only forwards there, because Apache often serves index.php first.
header('Location: index.html');
exit;

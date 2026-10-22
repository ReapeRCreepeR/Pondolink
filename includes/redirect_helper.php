
<?php

function redirectAfterPost(string $url): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Location: ' . $url, true, 303);
        exit();
    }
}

<?php

use Telegram\Bot\Helpers\Entities;

it('formats entities after non-ASCII text using UTF-16 offsets', function (string $text, int $offset, int $length, string $expected) {
    $html = Entities::format($text)
        ->withEntities([['type' => 'bold', 'offset' => $offset, 'length' => $length]])
        ->toHTML();

    expect($html)->toBe($expected);
})->with([
    'two byte character' => ['héllo bold', 6, 4, 'héllo <strong>bold</strong>'],
    'surrogate pair' => ['👍 done, see bold', 13, 4, '👍 done, see <strong>bold</strong>'],
    'cyrillic' => ['Привет мир', 7, 3, 'Привет <strong>мир</strong>'],
    'entity itself is an emoji' => ['ok 👍 then', 3, 2, 'ok <strong>👍</strong> then'],
]);

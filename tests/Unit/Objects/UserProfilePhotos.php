<?php

use Telegram\Bot\Objects\PhotoSize;
use Telegram\Bot\Objects\UserProfilePhotos;

it('maps photos as a list of PhotoSize lists', function () {
    $photos = UserProfilePhotos::make([
        'total_count' => 2,
        'photos' => [
            [
                ['file_id' => 'small', 'file_unique_id' => 'small-unique', 'width' => 160, 'height' => 160],
                ['file_id' => 'big', 'file_unique_id' => 'big-unique', 'width' => 640, 'height' => 640],
            ],
            [
                ['file_id' => 'second', 'file_unique_id' => 'second-unique', 'width' => 160, 'height' => 160],
            ],
        ],
    ]);

    expect($photos->photos)->toHaveCount(2);
    expect($photos->photos[0])->toHaveCount(2);
    expect($photos->photos[0][0])->toBeInstanceOf(PhotoSize::class);
    expect($photos->photos[0][0]->fileId)->toBe('small');
    expect($photos->photos[0][1]->fileId)->toBe('big');
    expect($photos->photos[1][0]->fileId)->toBe('second');
});

it('maps an empty photos list', function () {
    $photos = UserProfilePhotos::make(['total_count' => 0, 'photos' => []]);

    expect($photos->photos)->toHaveCount(0);
});

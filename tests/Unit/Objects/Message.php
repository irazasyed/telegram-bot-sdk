<?php

use Telegram\Bot\Objects\Message;
use Telegram\Bot\Objects\PhotoSize;

it('reports false for a failed response or a message without a status', function () {
    expect(Message::make(['ok' => false, 'result' => []])->getStatus())->toBeFalse()
        ->and(Message::make(['message_id' => 42])->getStatus())->toBeFalse();
});

it('reads the current status from an unwrapped message', function () {
    $message = Message::make(['ok' => true]);
    $message->put('ok', false);

    expect($message->getStatus())->toBeFalse();
});

it('inits one to many relation', function () {
    $message = Message::make([
        'photo' => [
            ['file_id' => ''],
            ['file_id' => ''],
            ['file_id' => ''],
            ['file_id' => ''],
        ],
    ]);

    expect($message->photo)->toBeIterable();
    expect($message->photo)->toHaveCount(4);
    expect($message->photo[0])->toBeInstanceOf(PhotoSize::class);
    expect($message->photo[1])->toBeInstanceOf(PhotoSize::class);
    expect($message->photo[2])->toBeInstanceOf(PhotoSize::class);
    expect($message->photo[3])->toBeInstanceOf(PhotoSize::class);
});

it('returns the delete_chat_photo service flag as is', function () {
    $message = Message::make([
        'delete_chat_photo' => true,
    ]);

    expect($message->deleteChatPhoto)->toBeTrue();
    expect($message->objectType())->toBe('delete_chat_photo');
});

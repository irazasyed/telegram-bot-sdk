<?php

use Telegram\Bot\Api;
use Telegram\Bot\Exceptions\TelegramSDKException;
use Telegram\Bot\Methods\Update;
use Telegram\Bot\Tests\Traits\GuzzleMock;

uses(Update::class, GuzzleMock::class);
test('a webhook url must use secure http', function () {
    $this->expectException(TelegramSDKException::class);
    $this->setWebhook([
        'url' => 'http://example.com',
    ]);
});

test('a webhook must have a valid url', function () {
    $this->expectException(TelegramSDKException::class);
    $this->setWebhook([
        'url' => 'not a valid url',
    ]);
});

test('a self-hosted Bot API server accepts an http webhook url', function () {
    $client = $this->getGuzzleHttpClient([$this->makeFakeServerResponse(true)]);
    $api = new Api('TOKEN', false, $client, 'http://127.0.0.1:8081/bot');

    expect($api->setWebhook(['url' => 'http://127.0.0.1/webhook']))->toBeTrue();
});

test('a self-hosted Bot API server still rejects other url schemes', function () {
    $api = new Api('TOKEN', false, null, 'http://127.0.0.1:8081/bot');

    $api->setWebhook(['url' => 'ftp://127.0.0.1/webhook']);
})->throws(TelegramSDKException::class, 'HTTPS');

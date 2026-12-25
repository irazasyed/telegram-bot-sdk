<?php

use Telegram\Bot\Api;
use Telegram\Bot\FileUpload\InputFile;
use Telegram\Bot\Keyboard\Keyboard;
use Telegram\Bot\Objects\InlineQuery\InlineQueryResultArticle;
use Telegram\Bot\Tests\Traits\GuzzleMock;

uses(GuzzleMock::class);

beforeEach(function () {
    $this->entities = [['type' => 'bold', 'offset' => 0, 'length' => 2]];
    $this->keyboard = ['inline_keyboard' => [[['text' => 'Yes', 'callback_data' => 'yes']]]];

    $this->send = function (string $method, array $params, bool|array $result = ['message_id' => 1]) {
        $client = $this->getGuzzleHttpClient([$this->makeFakeServerResponse($result)]);
        (new Api('TELEGRAM_TOKEN', false, $client))->{$method}($params);

        return $this->getHistory()->first()['request'];
    };

    $this->sendForm = function (string $method, array $params, bool|array $result = ['message_id' => 1]): array {
        parse_str((string) ($this->send)($method, $params, $result)->getBody(), $form);

        return $form;
    };

    $this->sendQuery = function (string $method, array $params, bool|array $result = []): array {
        parse_str(($this->send)($method, $params, $result)->getUri()->getQuery(), $query);

        return $query;
    };

    $this->sendDocument = function (array $params): array {
        $file = InputFile::createFromContents('file contents', 'file.txt');
        $request = ($this->send)('sendDocument', ['chat_id' => 1, 'document' => $file] + $params);
        $boundary = '--'.substr($request->getHeaderLine('Content-Type'), strlen('multipart/form-data; boundary='));

        return collect(explode($boundary, (string) $request->getBody()))
            ->filter(fn (string $part): bool => str_contains($part, 'name="'))
            ->mapWithKeys(function (string $part): array {
                [$headers, $contents] = explode("\r\n\r\n", $part, 2);
                preg_match('/name="([^"]*)"/', $headers, $name);

                return [$name[1] => substr($contents, 0, -2)];
            })
            ->all();
    };
});

it('sends array parameters of a POST request as JSON', function () {
    $form = ($this->sendForm)('sendMessage', [
        'chat_id' => 1,
        'text' => 'Hi',
        'entities' => $this->entities,
        'link_preview_options' => ['is_disabled' => true],
        'reply_markup' => $this->keyboard,
    ]);

    expect($form)->toBe([
        'chat_id' => '1',
        'text' => 'Hi',
        'entities' => json_encode($this->entities),
        'link_preview_options' => '{"is_disabled":true}',
        'reply_markup' => json_encode($this->keyboard),
    ]);
});

it('sends array parameters of a GET request as JSON', function () {
    $query = ($this->sendQuery)('getUpdates', ['offset' => 3, 'allowed_updates' => ['message', 'callback_query']]);

    expect($query)->toBe(['offset' => '3', 'allowed_updates' => '["message","callback_query"]']);
});

it('sends array parameters of a file upload as JSON', function () {
    $parts = ($this->sendDocument)([
        'caption' => 'Hi',
        'caption_entities' => $this->entities,
        'reply_markup' => $this->keyboard,
    ]);

    expect($parts)->toBe([
        'chat_id' => '1',
        'document' => 'file contents',
        'caption' => 'Hi',
        'caption_entities' => json_encode($this->entities),
        'reply_markup' => json_encode($this->keyboard),
    ]);
});

it('sends collections and SDK objects as JSON', function () {
    $article = InlineQueryResultArticle::make(['id' => '1', 'title' => 'Title']);

    $list = ($this->sendForm)('answerInlineQuery', ['inline_query_id' => '1', 'results' => [$article]], true);
    $collection = ($this->sendForm)('answerInlineQuery', ['inline_query_id' => '1', 'results' => collect([$article])], true);

    expect($list['results'])->toBe('[{"id":"1","title":"Title","type":"article"}]')
        ->and($collection['results'])->toBe($list['results']);
});

it('does not encode parameters that are already strings', function () {
    $entities = json_encode($this->entities);
    $keyboard = Keyboard::make($this->keyboard);
    $params = ['entities' => $entities, 'reply_markup' => $keyboard];
    $expected = ['entities' => $entities, 'reply_markup' => json_encode($this->keyboard)];

    expect(($this->sendForm)('sendMessage', $params))->toBe($expected)
        ->and(($this->sendDocument)($params))->toMatchArray($expected)
        ->and(($this->sendQuery)('getChat', $params, ['id' => 1]))->toBe($expected);
});

it('leaves out empty array parameters', function () {
    expect(($this->sendForm)('sendMessage', ['text' => 'Hi', 'reply_parameters' => []]))->toBe(['text' => 'Hi'])
        ->and(($this->sendQuery)('getMyCommands', ['scope' => []]))->toBe([]);
});

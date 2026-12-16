<?php

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Stream;
use Prophecy\PhpUnit\ProphecyTrait;
use Telegram\Bot\Api;
use Telegram\Bot\Events\UpdateEvent;
use Telegram\Bot\Events\UpdateWasReceived;
use Telegram\Bot\Exceptions\CouldNotUploadInputFile;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Telegram\Bot\Exceptions\TelegramSDKException;
use Telegram\Bot\FileUpload\InputFile;
use Telegram\Bot\HttpClients\GuzzleHttpClient;
use Telegram\Bot\HttpClients\HttpClientInterface;
use Telegram\Bot\Objects\File;
use Telegram\Bot\Objects\InputRichMessage;
use Telegram\Bot\Objects\Message;
use Telegram\Bot\Objects\TelegramObject;
use Telegram\Bot\Objects\Update;
use Telegram\Bot\Objects\WebhookInfo;
use Telegram\Bot\TelegramResponse;
use Telegram\Bot\Tests\Fixtures\Events\ListenerSpy;
use Telegram\Bot\Tests\Traits\CommandGenerator;
use Telegram\Bot\Tests\Traits\GuzzleMock;

uses(ProphecyTrait::class, GuzzleMock::class, CommandGenerator::class);

beforeEach(function () {
    $this->httpClient = $this->getGuzzleHttpClient();
    $this->api = api($this->httpClient);
});

function api($client = null, $token = 'TELEGRAM_TOKEN', bool $async = false): Api
{
    return new Api($token, $async, $client);
}

/** Create Request to emulate income Request from Telegram. */
function createIncomeWebhookRequestInstance(array $updateData): Request
{
    return new Request('POST', 'any', [], json_encode($updateData, JSON_THROW_ON_ERROR));
}

it('uses the default Guzzle http client if none is specified', function () {
    $httpClientHandler = $this->api->getClient()->getHttpClientHandler();

    expect($httpClientHandler)->toBeInstanceOf(GuzzleHttpClient::class);
});

it('resolves the http client handler from a class string', function () {
    $httpClient = api(GuzzleHttpClient::class)->getClient()->getHttpClientHandler();

    expect($httpClient)->toBeInstanceOf(GuzzleHttpClient::class);
});

it('throws an exception when the http client handler class string is invalid', function () {
    api(stdClass::class);
})->throws(TelegramSDKException::class, 'The httpClientHandler parameter must be a valid class-string implementing HttpClientInterface.');

it('throws an exception when the http client handler cannot be instantiated', function () {
    api(HttpClientInterface::class);
})->throws(TelegramSDKException::class, 'The httpClientHandler class must be instantiable without constructor arguments.');

it('throws an exception when the http client handler requires constructor arguments', function () {
    $httpClientHandler = new class('required argument') extends GuzzleHttpClient
    {
        public function __construct(string $requiredArgument)
        {
            parent::__construct();
        }
    };

    api($httpClientHandler::class);
})->throws(TelegramSDKException::class, 'The httpClientHandler class must be instantiable without constructor arguments.');

it('uses a Guzzle client with a mock queue without error', function () {
    expect($this->api)->toBeInstanceOf(Api::class);
});

it('uses a normal Guzzle client with no mock queue without error')
    ->expect(api())
    ->toBeInstanceOf(Api::class);

it('returns an empty array if there are no updates', function () {
    $fakeResponse = $this->makeFakeServerResponse([]);

    $api = api($this->getGuzzleHttpClient([$fakeResponse]));
    $result = $api->getUpdates();

    expect($result)->toBeArray()
        ->and($result)->toBeEmpty();
});

it('uses the correct bot url when a request is made', function () {
    $fakeResponse = $this->makeFakeServerResponse([]);

    $api = api($this->getGuzzleHttpClient([$fakeResponse]), 'Special_Bot_Token');
    $api->getMe();

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();

    expect($request->getUri()->getScheme())->toEqual('https')
        ->and($request->getUri()->getHost())->toEqual('api.telegram.org')
        ->and($request->getUri()->getPath())->toEqual('/botSpecial_Bot_Token/getMe');
});

test('the correct request query string is created when a get method has parameters', function () {
    $data = [];
    $fakeResponse = $this->makeFakeServerResponse($data);

    $api = api($this->getGuzzleHttpClient([$fakeResponse]), 'Special_Bot_Token');
    $api->getChatMember([
        'chat_id' => 123456789,
        'user_id' => 888888888,
    ]);

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();

    expect($request->getBody())->toEqual('') // 'The get request had a body when it should be blank.'
        ->and($request->getUri()->getScheme())->toEqual('https')
        ->and($request->getUri()->getHost())->toEqual('api.telegram.org')
        ->and($request->getUri()->getPath())->toEqual('/botSpecial_Bot_Token/getChatMember')
        ->and($request->getUri()->getQuery())->toEqual('chat_id=123456789&user_id=888888888');
});

test('the correct request body data is created when a post method has parameters', function () {
    $data = [];
    $fakeResponse = $this->makeFakeServerResponse($data);

    $api = api($this->getGuzzleHttpClient([$fakeResponse]), 'Special_Bot_Token');
    $api->sendMessage(sendMessage());

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();

    expect($request->getBody())->toBeInstanceOf(Stream::class)
        ->and((string) $request->getBody())->toEqual(http_build_query(sendMessage()))
        ->and($request->getUri()->getScheme())->toEqual('https')
        ->and($request->getUri()->getHost())->toEqual('api.telegram.org')
        ->and($request->getUri()->getPath())->toEqual('/botSpecial_Bot_Token/sendMessage')
        ->and($request->getUri()->getQuery())->toEqual('');
});

test('sendMessage keeps the response status separate from the message', function () {
    $data = ['message_id' => 42, 'text' => 'Hello'];
    $api = api($this->getGuzzleHttpClient([$this->makeFakeServerResponse($data)]), 'Special_Bot_Token');

    $message = $api->sendMessage(sendMessage());

    expect($message->getStatus())->toBeTrue()
        ->and($message->getRawResponse())->toBe($data);
});

test('rich message methods serialize InputRichMessage for the correct endpoints', function () {
    $markdown = new InputRichMessage([
        'markdown' => "# Status\n\nAll systems operational.",
    ]);
    $draftHtml = new InputRichMessage([
        'html' => '<tg-thinking>Thinking...</tg-thinking>',
    ]);
    $editedHtml = new InputRichMessage([
        'html' => '<h1>Updated</h1>',
    ]);
    $client = $this->getGuzzleHttpClient([
        $this->makeFakeServerResponse([
            'message_id' => 42,
            'date' => 1_700_000_000,
            'chat' => ['id' => 123, 'type' => 'private'],
            'rich_message' => [
                'blocks' => [['type' => 'paragraph', 'text' => 'All systems operational.']],
            ],
        ]),
        $this->makeFakeServerResponse(true),
        $this->makeFakeServerResponse([
            'message_id' => 42,
            'date' => 1_700_000_000,
            'chat' => ['id' => 123, 'type' => 'private'],
        ]),
    ]);
    $api = api($client, 'Special_Bot_Token');

    $message = $api->sendRichMessage([
        'chat_id' => 123,
        'rich_message' => $markdown,
    ]);
    $draftSent = $api->sendRichMessageDraft([
        'chat_id' => 123,
        'draft_id' => 7,
        'rich_message' => $draftHtml,
    ]);
    $editedMessage = $api->editMessageText([
        'chat_id' => 123,
        'message_id' => 42,
        'rich_message' => $editedHtml,
    ]);

    $requests = $this->getHistory()->pluck('request')->values();
    parse_str((string) $requests[0]->getBody(), $sendBody);
    parse_str((string) $requests[1]->getBody(), $draftBody);
    parse_str((string) $requests[2]->getBody(), $editBody);

    expect($message)->toBeInstanceOf(Message::class)
        ->and($message->richMessage)->toBeInstanceOf(TelegramObject::class)
        ->and($draftSent)->toBeTrue()
        ->and($editedMessage)->toBeInstanceOf(Message::class)
        ->and($requests[0]->getUri()->getPath())->toBe('/botSpecial_Bot_Token/sendRichMessage')
        ->and($sendBody['rich_message'])->toBe($markdown->toJson(JSON_THROW_ON_ERROR))
        ->and($requests[1]->getUri()->getPath())->toBe('/botSpecial_Bot_Token/sendRichMessageDraft')
        ->and($draftBody['rich_message'])->toBe($draftHtml->toJson(JSON_THROW_ON_ERROR))
        ->and($requests[2]->getUri()->getPath())->toBe('/botSpecial_Bot_Token/editMessageText')
        ->and($editBody['rich_message'])->toBe($editedHtml->toJson(JSON_THROW_ON_ERROR));
});

it('returns decoded update objects when updates are available', function () {
    $replyFromTelegram1 = $this->makeFakeServerResponse(updatesPayload());
    $replyFromTelegram2 = $this->makeFakeServerResponse(updatesPayload2());

    $api = api($this->getGuzzleHttpClient([$replyFromTelegram1, $replyFromTelegram2]));
    $firstUpdates = $api->getUpdates();
    $secondUpdates = $api->getUpdates();

    expect($firstUpdates)->toHaveCount(2)
        ->and($firstUpdates[0]->updateId)->toEqual('377695760')
        ->and($firstUpdates[0]->message->text)->toEqual('Test1')
        ->and($firstUpdates[1]->updateId)->toEqual('377695761')
        ->and($firstUpdates[1]->message->text)->toEqual('Test2')
        ->and($secondUpdates)->toHaveCount(2)
        ->and($secondUpdates[0]->updateId)->toEqual('377695762')
        ->and($secondUpdates[0]->message->text)->toEqual('Test3')
        ->and($secondUpdates[1]->updateId)->toEqual('377695763')
        ->and($secondUpdates[1]->message->text)->toEqual('Test4');
});

it('throws an exception if a method called does not exist', function () {
    $this->api->badMethod();
})->throws(BadMethodCallException::class);

it('checks the last response property gets populated after a request', function () {
    $data = [
        [
            'update_id' => 377_695_760,
        ],
    ];
    $replyFromTelegram = $this->makeFakeServerResponse($data);
    $api = api($this->getGuzzleHttpClient([$replyFromTelegram]));

    expect($api->getLastResponse())->toBeEmpty();

    $api->getUpdates();

    $lastResponse = $api->getLastResponse();
    expect($lastResponse)->not->toBeEmpty();

    if ($lastResponse !== null) {
        expect($lastResponse->getDecodedBody()['result'][0]['update_id'])->toEqual('377695760')
            ->and($lastResponse)->toBeInstanceOf(TelegramResponse::class);
    }
});

it('throws an exception if the api response is not ok', function () {
    $badUpdateReply = $this->makeFakeServerErrorResponse(123, 'BadResponse Test');
    $api = api($this->getGuzzleHttpClient([$badUpdateReply]));

    $api->getUpdates();
})->throws(TelegramResponseException::class, 'BadResponse Test');

it('throws exception if invalid chat action is sent', function () {
    api()->sendChatAction(['action' => 'zzz']);
})->throws(TelegramSDKException::class);

it('can use async promises to send requests', function () {
    $data = [
        [
            'update_id' => 377695763,
        ],
    ];
    $replyFromTelegram = $this->makeFakeServerResponse($data);
    $api = api($this->getGuzzleHttpClient([$replyFromTelegram]), 'TOKEN', true);

    // TODO: Add raw response object to telegram response and make assertions on it.
    $user = $api->getMe();
    expect($user)->toBeEmpty();
});

it('allows a file id to be used when using a method that involves a file upload', function () {
    $data = [];
    $api = api($this->getGuzzleHttpClient([$this->makeFakeInboundUpdate($data)]));

    $result = $api->sendDocument([
        'chat_id' => 123456789,
        'document' => 'AwADBAADYwADO1wlBuF1ogMa7HnMAg',
    ]);

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();

    expect($result)->toBeInstanceOf(Message::class);
    $this->assertStringContainsString('document=AwADBAADYwADO1wlBuF1ogMa7HnMAg', (string) $request->getBody());
});

it('requires all file uploads except file id to be created with file input object', function ($type) {
    api()->sendDocument(['chat_id' => 123456789, 'document' => $type]);
})->with([
    ['/local/path/to/file.pdf'],
    ['https://example.com/file.pdf'],
    [fopen('php://input', 'rb')],
    [streamFor('testData')],
])
    ->throws(TelegramSDKException::class);

it('throws an exception if the param key used to upload file does not match the method being used', function () {
    // We want to send a document but the params have a voice key instead.
    $this->api->sendDocument([
        'chat_id' => 123456789,
        'voice' => InputFile::create(fopen('php://input', 'rb'), 'Myvoice.ogg'),
    ]);
})->throws(CouldNotUploadInputFile::class);

test('a stream not created from an actual file can be used as a file upload', function () {
    $stream = streamFor('This is some text');
    $data = [];
    $api = api($this->getGuzzleHttpClient([$this->makeFakeInboundUpdate($data)]));

    $result = $api->sendDocument([
        'chat_id' => '123456789',
        'document' => InputFile::create($stream, 'myFile.txt'),
    ]);

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();
    $body = (string) $request->getBody();

    expect($result)->toBeInstanceOf(Message::class);
    $this->assertStringContainsString('This is some text', $body);
    $this->assertStringContainsString('Content-Disposition: form-data; name="document"; filename="myFile.txt"', $body);
});

test('a file that does not exist should throw an error when being uploaded', function () {
    api()->sendDocument([
        'chat_id' => '123456789',
        'document' => InputFile::create('/path/to/nonexisting/file/test.pdf'),
    ]);
})->throws(CouldNotUploadInputFile::class);

it('can upload a file properly using the correct multipart data', function () {
    $data = [];
    $api = api($this->getGuzzleHttpClient([$this->makeFakeInboundUpdate($data)]));

    // We can use any file input here, for testing a stream is quick and easy.
    $api->sendDocument([
        'chat_id' => 123456789,
        'document' => InputFile::create(streamFor('Some text'), 'testing.txt'),
    ]);

    /** @var Request $request */
    $request = $this->getHistory()->pluck('request')->first();
    $body = (string) $request->getBody();

    $this->assertStringContainsString('Content-Disposition: form-data; name="chat_id"', $body);
    $this->assertStringContainsString('Content-Disposition: form-data; name="document"; filename="testing.txt"', $body);
    expect($request->getMethod())->toEqual('POST');
    $this->assertStringContainsString('multipart/form-data;', $request->getHeaderLine('Content-Type'));
});

it('can set a webhook with its own certificate successfully', function () {
    // Probably not the best way to attempt to create a file on a server.
    // Help appreciated.
    $fakeFile = fopen('php://temp', 'wb+');
    fwrite($fakeFile, pubKey());
    fseek($fakeFile, 0);

    // Set up the responses the fake telegram server should reply with.
    $api = api($this->getGuzzleHttpClient([
        $this->makeFakeServerResponse(true),
        $this->makeFakeServerResponse(true),
    ]));

    // If the user uses the INPUTFILE class to send the webhook cert, the filename will override our default
    // setting of certificate.pem
    $api->setWebhook([
        'url' => 'https://example.com',
        'certificate' => InputFile::create(streamFor(pubKey()), 'public.key'),
    ]);

    // If the user uses just a string to the path/filename of the webhook cert.
    $api->setWebhook([
        'url' => 'https://example.com',
        'certificate' => $fakeFile,
    ]);

    $response1 = (string) $this->getHistory()->pluck('request')->get(0)->getBody();
    $response2 = (string) $this->getHistory()->pluck('request')->get(1)->getBody();

    $this->assertStringContainsString('Content-Disposition: form-data; name="certificate"; filename="public.key"', $response1);
    $this->assertStringContainsString('THISISSOMERANDOMKEYDATA', $response1);
    $this->assertStringContainsString('Content-Disposition: form-data; name="certificate"; filename="certificate.pem"', $response2);
    $this->assertStringContainsString('THISISSOMERANDOMKEYDATA', $response1);
});

test('check the webhook works and can dispatch an event', function () {
    $listener = new ListenerSpy;

    $api = api($this->httpClient);
    $api->on(UpdateWasReceived::class, $listener);

    $incomeWebhookRequest = createIncomeWebhookRequestInstance([]);

    $update = $api->getWebhookUpdate(true, $incomeWebhookRequest);

    expect($update)->toBeEmpty()
        ->and($listener->numberOfTimeCalled())->toBe(1);
});

it('dispatches 3 events of update event type', function () {
    $listener = new ListenerSpy;

    $api = api($this->httpClient);
    $api->on('update', $listener);
    $api->on('message', $listener);
    $api->on('message.text', $listener);

    $incomeWebhookRequest = createIncomeWebhookRequestInstance([
        'message' => [ // to help SDK to detect Update of "message" type and send 2nd event (with name "message")
            'text' => 'any', // to help SDK to detect message type and send 3rd event (with name "message.text")
        ],
    ]);

    $api->getWebhookUpdate(true, $incomeWebhookRequest);

    $allEvents = $listener->events;

    expect($listener->numberOfTimeCalled())->toBe(3)
        ->and($allEvents)->toHaveKey(UpdateEvent::NAME)
        ->and($allEvents)->toHaveKey('message')
        ->and($allEvents)->toHaveKey('message.text')
        ->and($allEvents[UpdateEvent::NAME])->toHaveCount(1)
        ->and($allEvents['message'])->toHaveCount(1)
        ->and($allEvents['message.text'])->toHaveCount(1);
});

it('can get the webhook info', function () {
    $api = api($this->getGuzzleHttpClient([
        $this->makeFakeServerResponse([
            'url' => 'https://example.com',
            'has_custom_certificate' => true,
            'pending_update_count' => 0,
            'last_error_date' => 0,
            'last_error_message' => '',
            'max_connections' => 40,
        ]),
    ]));

    $response = $api->getWebhookInfo();

    expect($response)->toBeInstanceOf(WebhookInfo::class)
        ->and($response->url)->toEqual('https://example.com')
        ->and($response->hasCustomCertificate)->toBeTrue()
        ->and($response->pendingUpdateCount)->toEqual(0)
        ->and($response->lastErrorDate)->toEqual(0)
        ->and($response->lastErrorMessage)->toEqual('')
        ->and($response->maxConnections)->toEqual(40);
});

test('the commands handler can get all commands', function () {
    $this->api->addCommands($this->commandGenerator(4)->all());

    $commands = $this->api->getCommandBus()->getCommands();

    expect($commands)->toHaveCount(4);
});

test('the command handler can use get updates to process updates and mark updates read', function () {
    $updateData = $this->makeFakeServerResponse(updatesPayload());
    $markAsReadData = $this->makeFakeServerResponse([]);
    $api = api($this->getGuzzleHttpClient([$updateData, $markAsReadData]));

    $updates = collect($api->commandsHandler());
    $markAsReadRequest = $this->getHistory()->pluck('request')->last();

    $updates->each(function ($update): void {
        expect($update)->toBeInstanceOf(Update::class);
    });

    expect($updates->first()->getMessage()->text)->toEqual('Test1')
        ->and($updates->first()->updateId)->toEqual('377695760');

    $this->assertStringContainsString('offset=377695762&limit=1', $markAsReadRequest->getUri()->getQuery());
});

test('the command handler when using webhook to process updates for commands will return the update', function () {
    $updateData = $this->makeFakeServerResponse([]);
    $api = api($this->getGuzzleHttpClient([$updateData]));

    // We cannot mock out the php://input stream, so we can't send any test data.
    // Instead, we can only just check it returns back an update object.
    $update = $api->commandsHandler(true);

    expect($update)->toBeInstanceOf(Update::class);
});

test('downloading a file fetches it over http when the file path is relative', function () {
    $fileContents = 'remote file contents';
    $response = new Response(200, [], $fileContents);
    $api = api($this->getGuzzleHttpClient([$response]));

    $destination = sys_get_temp_dir().'/telegram-bot-sdk-test-'.uniqid().'/file.jpg';

    try {
        $file = new File([
            'file_id' => 'ABC',
            'file_unique_id' => 'ABC',
            'file_path' => 'photos/file_0.jpg',
        ]);

        $api->downloadFile($file, $destination);

        $request = $this->getHistory()->pluck('request')->first();

        expect($this->getHistory())->toHaveCount(1)
            ->and((string) $request->getUri())->toEqual('https://api.telegram.org/file/botTELEGRAM_TOKEN/photos/file_0.jpg')
            ->and(file_get_contents($destination))->toEqual($fileContents);
    } finally {
        @unlink($destination);
        @rmdir(dirname($destination));
    }
});

test('downloading a file reads it directly from disk when the file path is an absolute local path', function () {
    // A Bot API server started with --local returns an absolute file_path instead of a
    // relative one, and does not serve file contents over HTTP in that mode, so the SDK
    // must read the file directly off disk rather than issuing an HTTP request for it.
    $api = api($this->getGuzzleHttpClient([]));

    $source = tempnam(sys_get_temp_dir(), 'telegram-bot-sdk-test-source-');
    file_put_contents($source, 'local file contents');
    $destination = sys_get_temp_dir().'/telegram-bot-sdk-test-'.uniqid().'/file.jpg';

    try {
        $file = new File([
            'file_id' => 'ABC',
            'file_unique_id' => 'ABC',
            'file_path' => $source,
        ]);

        $api->downloadFile($file, $destination);

        expect($this->getHistory())->toHaveCount(0)
            ->and(file_get_contents($destination))->toEqual('local file contents');
    } finally {
        @unlink($source);
        @unlink($destination);
        @rmdir(dirname($destination));
    }
});

test('downloading a file from an absolute local path throws when the file cannot be read', function () {
    $api = api($this->getGuzzleHttpClient([]));

    $destination = sys_get_temp_dir().'/telegram-bot-sdk-test-'.uniqid().'/file.jpg';

    $file = new File([
        'file_id' => 'ABC',
        'file_unique_id' => 'ABC',
        'file_path' => '/nonexistent/directory/file.jpg',
    ]);

    expect(fn () => $api->downloadFile($file, $destination))
        ->toThrow(TelegramSDKException::class);
});

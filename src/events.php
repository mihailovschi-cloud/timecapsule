<?php
// Domain events published to Amazon SNS (topic SNS_TOPIC_ARN).
//
// The web app only announces what happened ("capsule.sealed"). Sending the e-mail
// (writing the notification row) is done later by the timecapsule-mailer Lambda,
// which reads the events from an SQS queue. See docs/events.md for the message format.

use Aws\Sns\SnsClient;

function sns_client(): SnsClient
{
    static $client = null;
    if ($client === null) {
        $client = new SnsClient([
            'region' => config('AWS_REGION', 'eu-central-1'),
            'version' => 'latest',
        ]);
    }
    return $client;
}

// Random UUID v4. It identifies the event, so a repeated delivery can be recognised.
function event_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

// Publish "capsule.sealed". The event carries only what the receiver needs:
// ids, the recipient address, the title and the open time. No capsule text, no file.
function publish_capsule_sealed(array $capsule, string $recipient): void
{
    $topic = config('SNS_TOPIC_ARN');
    if ($topic === null || $topic === '') {
        throw new RuntimeException('SNS_TOPIC_ARN is not set.');
    }

    $event = [
        'event_id' => event_uuid(),
        'event_type' => 'capsule.sealed',
        'occurred_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'capsule_id' => (int) $capsule['id'],
        'user_id' => (int) $capsule['user_id'],
        'recipient' => $recipient,
        'title' => $capsule['title'],
        'open_at' => $capsule['open_at'],
    ];

    sns_client()->publish([
        'TopicArn' => $topic,
        'Message' => json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        // The subscription filter policy looks at this attribute.
        'MessageAttributes' => [
            'event_type' => ['DataType' => 'String', 'StringValue' => 'capsule.sealed'],
        ],
    ]);
}

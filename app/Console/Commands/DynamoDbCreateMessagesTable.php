<?php

namespace App\Console\Commands;

use App\Models\DynamoMessage;

class DynamoDbCreateMessagesTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-messages-table';

    protected $description = 'Létrehozza a "messages" DynamoDB táblát (TTL + sparse GSI + Streams beállítással), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoMessage)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'match_id', 'AttributeType' => 'S'],
                ['AttributeName' => 'sort_key', 'AttributeType' => 'S'],
                ['AttributeName' => 'unread_recipient_id', 'AttributeType' => 'N'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'match_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
            ],
            'GlobalSecondaryIndexes' => [
                [
                    'IndexName' => 'unread_recipient_id-index',
                    'KeySchema' => [
                        ['AttributeName' => 'unread_recipient_id', 'KeyType' => 'HASH'],
                        ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
                    ],
                    // Sparse index: csak az olvasatlan üzeneteken van jelen az
                    // unread_recipient_id attribútum, így ez a GSI mindig kicsi marad.
                    // Csak a kulcsok + expires_at (a lejárt üzenetek szűréséhez):
                    // ALL projekcióval minden olvasatlan üzenet teljes szövege a
                    // GSI-be is íródott, pedig a GSI-olvasók (olvasatlan-számláló,
                    // olvasottra jelölés) csak a kulcsokat használják - lásd
                    // ChatService::unreadMessageKeys().
                    'Projection' => [
                        'ProjectionType' => 'INCLUDE',
                        'NonKeyAttributes' => ['expires_at'],
                    ],
                ],
            ],
            // Real-time réteg (pl. Node.js) számára: minden írás/törlés (TTL
            // lejárat is) megjelenik a stream-en, ebből tud pl. websocket
            // push értesítést vagy egyéb reakciót építeni.
            'StreamSpecification' => [
                'StreamEnabled' => true,
                'StreamViewType' => 'NEW_AND_OLD_IMAGES',
            ],
        ];
    }

    protected function ttlAttribute(): ?string
    {
        return 'expires_at';
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (TTL: expires_at, GSI: unread_recipient_id-index, Streams: engedélyezve).";
    }
}

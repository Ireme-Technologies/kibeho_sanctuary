<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Reads the words on an uploaded poster or PDF with Claude, so an announcement
 * can be found by search engines and translated. The admin checks the text before saving.
 */
class PosterReader
{
    private const IMAGE_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    public function __construct(private ?Client $client = null)
    {
    }

    /** @return array{title: string, summary: string, body: string, language: string} */
    public function read(string $publicUrl): array
    {
        $path = $this->localPath($publicUrl);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $size = filesize($path);

        if ($extension === 'pdf') {
            abort_if($size > 30 * 1024 * 1024, 422, 'This PDF is too large to read. Please type the text.');
            $block = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode(file_get_contents($path))]];
        } elseif (isset(self::IMAGE_TYPES[$extension])) {
            abort_if($size > 5 * 1024 * 1024, 422, 'This picture is too large to read (over 5 MB). Please type the text.');
            $block = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => self::IMAGE_TYPES[$extension], 'data' => base64_encode(file_get_contents($path))]];
        } else {
            abort(422, 'Only pictures and PDF files can be read.');
        }

        $system = <<<'TXT'
        You copy the text of official announcements of the Shrine of Our Lady of Kibeho (Rwanda) so they can be published as web text.
        - Copy the words exactly as written, in the language of the document. Do not translate, correct or add anything.
        - Keep every date, time, name and place exactly.
        - title: the main heading. summary: one or two plain sentences saying what the announcement is about, in the same language.
        - body: the full text as simple HTML: <h3> for section headings (for example each day), <p> for lines, <strong> where the document uses bold, <ul><li> for lists. No other tags, no styles.
        - Leave out logos, stamps and signatures, but keep the name of the signing authority as the last line.
        - language: the ISO 639-1 code of the document's language (rw for Kinyarwanda).
        TXT;

        try {
            $message = $this->client()->beta->messages->create(
                model: (string) config('services.anthropic.model', 'claude-opus-5-5'),
                maxTokens: 16000,
                system: $system,
                messages: [[
                    'role' => 'user',
                    'content' => [$block, ['type' => 'text', 'text' => 'Copy the text of this announcement.']],
                ]],
                outputConfig: [
                    'effort' => 'low',
                    'format' => [
                        'type' => 'json_schema',
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'summary' => ['type' => 'string'],
                                'body' => ['type' => 'string'],
                                'language' => ['type' => 'string'],
                            ],
                            'required' => ['title', 'summary', 'body', 'language'],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            abort(503, 'The AI key in the server settings was refused. Check ANTHROPIC_API_KEY.');
        } catch (APIConnectionException) {
            abort(504, 'The AI service did not answer in time. Please try again.');
        } catch (APIStatusException $e) {
            report($e);
            abort(502, 'The AI service could not read this file. Please try again later.');
        }

        abort_if($message->stopReason === 'refusal', 422, 'The AI declined to read this file. Please type the text.');
        abort_if($message->stopReason === 'max_tokens', 422, 'This document is too long to read in one go. Please type the text.');

        $json = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = (array) json_decode($block->text, true);
                break;
            }
        }

        return [
            'title' => trim(strip_tags((string) ($json['title'] ?? ''))),
            'summary' => trim(strip_tags((string) ($json['summary'] ?? ''))),
            'body' => strip_tags((string) ($json['body'] ?? ''), '<h3><p><strong><em><ul><ol><li><br>'),
            'language' => strtolower(substr((string) ($json['language'] ?? ''), 0, 3)),
        ];
    }

    /** Only files uploaded to this site's own storage may be read. */
    private function localPath(string $publicUrl): string
    {
        $relative = parse_url($publicUrl, PHP_URL_PATH) ?: '';
        abort_unless(str_starts_with($relative, '/storage/'), 422, 'Upload the file first.');
        $root = realpath(storage_path('app/public'));
        $path = realpath($root.'/'.rawurldecode(substr($relative, strlen('/storage/'))));
        abort_unless($root && $path && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path), 404, 'The file was not found.');

        return $path;
    }

    private function client(): Client
    {
        abort_unless(AiTranslator::configured() || $this->client, 503,
            'AI reading is not set up yet: add ANTHROPIC_API_KEY to the server settings.');

        return $this->client ??= new Client(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 180.0]), 'maxRetries' => 1],
        );
    }
}

<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Facades\Files;
use Aimeos\Cms\Models\File;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Response;
use Laravel\Mcp\Request;


#[Name('add-file')]
#[Title('Add a media file from a URL or content')]
#[Description('Adds a new media file (image, video, audio, document) from a URL or base64 encoded content. Prefer the URL for large files. Automatically generates preview images for image files. Returns the created file as a JSON object, including the latest_id to pass to save-file when editing it.')]
class AddFile extends Tool
{
    use Concerns\Upload;

    protected const PERMISSIONS = ['file:add'];


    /**
     * Validates, ingests, and stores the remote or uploaded File requested by the MCP client.
     *
     * @param Request $request Authorized MCP tool request
     * @return \Laravel\Mcp\ResponseFactory Structured File data or validation error
     */
    protected function run( Request $request ) : \Laravel\Mcp\ResponseFactory
    {
        $v = $request->validate([
            'url' => 'required_without:content|prohibits:content|string|max:500|url:http,https',
            'content' => 'string|max:8388608',
            'disk' => 'sometimes|string|in:public,private',
            ...SaveFile::RULES,
        ], [
            'url.required_without' => 'You must specify the URL of the file to add, e.g., "https://example.com/image.jpg", or its base64 encoded content.',
            'content.max' => 'The file content must not exceed 8 MB, pass a URL instead.',
            'url.url' => 'The URL must be a valid "http" or "https" URL.',
        ] );

        $values = array_intersect_key( $v, array_flip( ['name', 'lang', 'tag', 'description', 'meta'] ) );
        $file = $this->upload( $v, fn( ?UploadedFile $upload ) => Files::add( $upload ?? $v['url'], $values, $request->user(), $v['disk'] ?? null ) );

        return Response::structured( Presenter::item( $file ) );
    }


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'url' => $schema->string()
                ->description('The URL of the file to add, e.g., "https://example.com/photo.jpg". Either "url" or "content" is required.'),
            'content' => $schema->string()
                ->description('Base64 encoded file content (optionally as data URI) if the file has no public URL. Up to 8 MB, only suitable for small files; pass "name" with file extension, e.g., "icon.svg".'),
            'disk' => $schema->string()
                ->enum( ['public', 'private'] )
                ->description('Storage visibility. Defaults to "public"; use "private" to protect it with page access.'),
            'name' => $schema->string()
                ->description('Display name for the file. If omitted, the URL or "file" is used as the name.'),
            'lang' => $schema->string()
                ->description('ISO language code, e.g., "en" or "de".'),
            'tag' => $schema->string()
                ->description('Tag to identify and group files, e.g. a campaign, deck or import batch ID.'),
            'description' => $schema->object()
                ->description('Multilingual description object, e.g., {"en": "A sunset photo", "de": "Ein Sonnenuntergangsfoto"}. Up to 10000 characters per language. Used as alt text for images.'),
            'meta' => $schema->object()
                ->description('Meta data of the file. Supported: "focus", the focal point of an image kept visible in cropped images as horizontal and vertical position in whole percent, e.g., {"focus": [30, 60]}, and the keys of the "file" schema returned by get-schemas.'),
        ];
    }
}

<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Tools;

use Aimeos\Cms\Facades\Files;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Response;
use Laravel\Mcp\Request;


#[Name('save-file')]
#[Title('Save file metadata or content')]
#[Description('Saves the name, tag, description, meta data like the focal point, language, or content of an existing media file. Pass "url" or "content" to replace the file itself. Creates a new draft version. Returns the updated file as a JSON object.')]
class SaveFile extends Tool
{
    use Concerns\Upload;

    protected const PERMISSIONS = ['file:save'];

    /**
     * Validation rules shared with add-file and search-files.
     */
    public const RULES = [
        'name' => 'string|max:255',
        'lang' => 'nullable|string|max:10',
        'tag' => 'string|max:40',
        'description' => 'array',
        'meta' => 'nullable|array',
    ];


    /**
     * Handle the tool request.
     */
    protected function run( Request $request ) : \Laravel\Mcp\ResponseFactory
    {
        $v = $request->validate([
            'id' => 'required|string|max:36',
            ...self::RULES,
            'latest_id' => 'required|string|max:36',
            'url' => 'prohibits:content|string|max:500|url:http,https',
            'content' => 'string|max:8388608',
        ], [
            'id.required' => 'You must specify the ID of the file to save.',
            'latest_id.required' => 'You must pass the latest_id returned by get-file, add-file, or a previous save-file so concurrent edits are detected.',
            'content.max' => 'The file content must not exceed 8 MB, pass a URL instead.',
            'url.url' => 'The URL must be a valid "http" or "https" URL.',
        ] );

        $input = array_diff_key( $v, array_flip( ['id', 'latest_id', 'content', 'url'] ) );

        // clients send back the existing meta data, whose size doesn't belong to a new video
        unset( $input['meta']['size'] );

        if( isset( $v['url'] ) ) {
            $input['path'] = $v['url'];
        }

        $file = $this->upload( $v, fn( ?UploadedFile $upload ) =>
            Files::save( $v['id'], $input, $request->user(), $v['latest_id'], $upload )
        );

        return Response::structured( Presenter::saved( Presenter::file( $file ), $file ) );
    }


    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public function schema( JsonSchema $schema ) : array
    {
        return [
            'id' => $schema->string()
                ->description( 'The UUID of the file to save. Use search-files to find the ID.' )
                ->required(),
            'name' => $schema->string()
                ->description( 'New display name for the file.' ),
            'lang' => $schema->string()
                ->description( 'ISO language code for the file, e.g., "en" or "de".' ),
            'tag' => $schema->string()
                ->description( 'Tag to identify and group files, e.g. a campaign, deck or import batch ID.' ),
            'description' => $schema->object()
                ->description( 'Multilingual description object, e.g., {"en": "A sunset photo", "de": "Ein Sonnenuntergangsfoto"}. Up to 10000 characters per language. Used as alt text for images.' ),
            'meta' => $schema->object()
                ->description( 'Meta data replacing the existing one; send all entries you want to keep. Supported: "focus", the focal point of an image kept visible in cropped images as horizontal and vertical position in whole percent, e.g., {"focus": [30, 60]}, and the keys of the "file" schema returned by get-schemas. The "size" is set automatically and passed values are ignored.' ),
            'url' => $schema->string()
                ->description( 'The URL of a file replacing the current file, e.g., "https://example.com/photo.jpg". Previews are regenerated for images.' ),
            'content' => $schema->string()
                ->description( 'Base64 encoded file content (optionally as data URI) replacing the current file if it has no public URL. Up to 8 MB, only suitable for small files; pass "name" with file extension, e.g., "icon.svg". Previews are regenerated for images.' ),
            'latest_id' => $schema->string()
                ->description( 'Required. The latest_id value returned by get-file, add-file, or your previous save-file for this file. Ensures edits made by another editor in the meantime are merged instead of overwritten.' )
                ->required(),
        ];
    }
}

<?php

namespace App\Models;

class LexiLingoImportFailure extends MongoDocument
{
    protected $table = 'lexilingo_import_failures';

    protected $fillable = ['entity', 'external_id', 'error_code', 'payload', 'errors'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'errors' => 'array',
        ];
    }
}

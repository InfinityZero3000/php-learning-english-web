<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Tương đương lỗi FOREIGN KEY ... ON DELETE RESTRICT của schema SQL cũ (HTTP 409). */
class DeleteRestrictedException extends ConflictHttpException
{
    public function __construct(public readonly string $model, public readonly string $referencedBy)
    {
        parent::__construct(class_basename($model).' is still referenced by '.class_basename($referencedBy).'.');
    }
}

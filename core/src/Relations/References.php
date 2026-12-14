<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Relations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;


/**
 * Many-to-many relation whose pivot rows only contain the keys.
 *
 * The pivot values are stored as plain object instead of a Pivot model, because
 * creating a model for each pivot row doubles the costs of loading the references.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 * @extends BelongsToMany<TRelatedModel, TDeclaringModel>
 */
class References extends BelongsToMany
{
    /**
     * Sets the pivot keys of the loaded models as plain object.
     *
     * @param array<int, TRelatedModel> $models Loaded models with the pivot columns
     */
    protected function hydratePivotRelation( array $models )
    {
        foreach( $models as $model ) {
            $model->setRelation( $this->accessor, (object) $this->migratePivotAttributes( $model ) );
        }
    }
}

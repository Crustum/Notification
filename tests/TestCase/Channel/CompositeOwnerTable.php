<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\ORM\Table;

/**
 * Table double with a composite primary key for channel tests.
 */
class CompositeOwnerTable extends Table
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('composite_owners');
        $this->setPrimaryKey(['tenant_id', 'id']);
    }
}

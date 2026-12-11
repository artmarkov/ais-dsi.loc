<?php
declare(strict_types=1);

namespace artsoft\behaviors;

use yii\base\Behavior;
use yii\db\ActiveRecord;

/**
 * Маскирует указанные атрибуты при чтении из БД:
 * наружу отдаётся NULL/0/false/'' (по типу колонки или явно),
 * при записи возвращается настоящее значение, если поле пользователь не менял.
 */
final class MaskOnReadBehavior extends Behavior
{
    /** Атрибуты, которые маскируются при чтении */
    public array $attributes = [];

    /** Явные маски: ['sign_message' => '']. Не задано — маска по типу колонки */
    public array $values = [];

    /** Настоящие значения, спрятанные при afterFind / afterSave */
    private array $stored = [];

    public function events(): array
    {
        return [
            ActiveRecord::EVENT_AFTER_FIND    => 'onAfterFind',
            ActiveRecord::EVENT_BEFORE_INSERT => 'onBeforeSave',
            ActiveRecord::EVENT_BEFORE_UPDATE => 'onBeforeSave',
            ActiveRecord::EVENT_AFTER_INSERT  => 'onAfterSave',
            ActiveRecord::EVENT_AFTER_UPDATE  => 'onAfterSave',
        ];
    }

    public function onAfterFind(): void
    {
        foreach ($this->attributes as $attr) {
            if ($this->ar()->isAttributeChanged($attr)) {
                continue; // значение пришло из load() — не трогаем
            }
            $this->stored[$attr] = $this->ar()->getAttribute($attr);
            $mask = $this->maskFor($attr);
            $this->ar()->setAttribute($attr, $mask);
            $this->ar()->setOldAttribute($attr, $mask); // атрибут не «грязный» — в UPDATE не попадёт
        }
    }

    public function onBeforeSave(): void
    {
        foreach ($this->attributes as $attr) {
            if (array_key_exists($attr, $this->stored)
                && $this->ar()->getAttribute($attr) === $this->maskFor($attr)
            ) {
                // поле пользователь не менял — возвращаем настоящее значение
                $this->ar()->setAttribute($attr, $this->stored[$attr]);
            }
        }
    }

    public function onAfterSave(): void
    {
        foreach ($this->attributes as $attr) {
            // актуальное (записанное) значение — в хранилище, наружу — маска
            $this->stored[$attr] = $this->ar()->getAttribute($attr);
            $mask = $this->maskFor($attr);
            $this->ar()->setAttribute($attr, $mask);
            $this->ar()->setOldAttribute($attr, $mask);
        }
    }

    /**
     * Маска по типу колонки или явное значение из $values
     */
    protected function maskFor(string $attr): mixed
    {
        if (array_key_exists($attr, $this->values)) {
            return $this->values[$attr];
        }

        return match ($this->ar()->getTableSchema()->getColumn($attr)?->phpType) {
        'boolean' => false,
            'integer' => 0,
            'double'  => 0.0,
            default   => null, // строки и прочее — NULL
        };
    }

    /**
     * Подсказка типа для IDE: owner — это ActiveRecord
     */
    private function ar(): ActiveRecord
    {
        /** @var ActiveRecord $owner */
        return $this->owner;
    }
}

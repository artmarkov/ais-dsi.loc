<?php
namespace artsoft\grid;

/**
 * SortableGridView extends \himiklab\sortablegrid\SortableGridView
 */

use himiklab\sortablegrid\SortableGridAsset;
use yii\helpers\Url;

class SortableGridView extends GridView
{
    /** @var string|array Sort action */
    public $sortableAction = ['sort'];
    public $pjax = false;

    /** добавлять ли автоматически колонку drag-хэндла первой колонкой */
    public $dragHandleColumn = true;

    public function init()
    {
        if ($this->dragHandleColumn) {
            array_unshift($this->columns, static::dragColumn());
        }

        parent::init();

        $this->sortableAction = Url::to($this->sortableAction);
    }

    public function run()
    {
        $this->registerWidget();
        parent::run();
    }

    protected function registerWidget()
    {
        $view = $this->getView();
        $view->registerJs("jQuery('#{$this->options['id']}').SortableGridView('{$this->sortableAction}');");
        SortableGridAsset::register($view);
    }

    public static function dragColumn(): array
    {
        return [
            'header' => '',
            'format' => 'raw',
            'filter' => false,
            'contentOptions' => ['style' => 'width: 30px; text-align: center;'],
            'value' => function ($model) {
                return '<i class="fa fa-arrows-alt drag-handle" title="Перетащите"></i>';
            },
        ];
    }
}

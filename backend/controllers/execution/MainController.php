<?php

namespace backend\controllers\execution;

class MainController extends \backend\controllers\DefaultController
{
    public $tabMenu = [
        ['label' => 'Расписания на подписи', 'url' => ['/execution/default/index']],
        ['label' => 'Расписания консультаций на подписи', 'url' => ['/execution/default/consult']],
        ['label' => 'Контроль выполнения планов и участия в мероприятиях', 'url' => ['/execution/default/perform']],
        ['label' => 'Контроль заполнения индивидуальных планов', 'url' => ['/execution/default/thematic']],
//        ['label' => 'Контроль заполнения журналов успеваемости', 'url' => ['/execution/default/progress']],
//        ['label' => 'Контроль проверок журналов успеваемости', 'url' => ['/execution/default/progress-confirm']],
        ['label' => 'Контроль проверок и заполнения журналов успеваемости', 'url' => ['/execution/default/progress']],
        ['label' => 'Контроль заполнения нагрузки преподавателя', 'url' => ['/execution/default/load']],
        ['label' => 'Контроль заполнения нагрузки индивидуальных планов', 'url' => ['/execution/default/load-studyplan']],
    ];
}
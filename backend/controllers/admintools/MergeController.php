<?php

namespace backend\controllers\admintools;

use backend\models\admintools\StudentMergeService;
use backend\models\admintools\ParentMergeService;
use Yii;
use yii\web\NotFoundHttpException;

class MergeController extends MainController
{
    public $tabMenu = [
        ['label' => 'Дубликаты записей учеников', 'url' => ['/admintools/merge/index']],
        ['label' => 'Дубликаты записей родителей', 'url' => ['/admintools/merge/parent']],
    ];

    public function actionIndex()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        return $this->render('index', [
            'dataProvider' => StudentMergeService::searchDataProvider(),
        ]);
    }

    public function actionView($id)
    {
        $id = (int)$id;

        // кластер = объединение групп по обоим признакам, как в гриде (UNION ALL)
        $ids = array_values(array_unique(array_merge(
            StudentMergeService::findGroupIds($id, StudentMergeService::MODE_FIO) ?? [],
            StudentMergeService::findGroupIds($id, StudentMergeService::MODE_SERT) ?? []
        )));

        if (count($ids) < 2) {
            throw new NotFoundHttpException('Дубли не найдены: возможно, запись уже объединена или удалена.');
        }
        sort($ids);

        return $this->render('view', [
            'data' => StudentMergeService::getMergeData($ids),
            'ids' => $ids,
        ]);
    }


    public function actionMerge()
    {
        $post = Yii::$app->request->post();

        $masterId = (int)($post['master'] ?? 0);
        $ids = array_filter(array_map('intval', explode(',', $post['ids'] ?? '')));

        if (!$ids || !in_array($masterId, $ids, true)) {
            Yii::$app->session->setFlash('danger', 'Не выбран мастер или некорректный набор записей.');
            return $this->redirect(['index']);
        }

        $stats = StudentMergeService::merge(
            $masterId,
            $ids,
            (array)($post['f'] ?? []),
            (array)($post['keep'] ?? [])
        );

        Yii::$app->session->setFlash('success',
            "Объединение выполнено: перенесено зависимостей — {$stats['moved']}, удалено зависимостей — {$stats['deleted_deps']}, удалено дублей — {$stats['deleted_students']}.");
        return $this->redirect(['index']);
    }


    public function actionParent()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        return $this->render('parent', [
            'dataProvider' => ParentMergeService::searchDataProvider(),
        ]);
    }

    public function actionParentView($id)
    {
        $id = (int)$id;

        // кластер = объединение групп по обоим признакам, как в гриде (UNION ALL)
        $ids = array_values(array_unique(array_merge(
            ParentMergeService::findGroupIds($id, ParentMergeService::MODE_FIO) ?? [],
            ParentMergeService::findGroupIds($id, ParentMergeService::MODE_SERT) ?? []
        )));

        if (count($ids) < 2) {
            throw new NotFoundHttpException('Дубли не найдены: возможно, запись уже объединена или удалена.');
        }
        sort($ids);

        return $this->render('parent-view', [
            'data' => ParentMergeService::getMergeData($ids),
            'ids' => $ids,
            'warnings' => ParentMergeService::mergeWarnings($ids),
        ]);
    }

    public function actionParentMerge()
    {
        $post = Yii::$app->request->post();

        $masterId = (int)($post['master'] ?? 0);
        $ids = array_filter(array_map('intval', explode(',', $post['ids'] ?? '')));

        if (!$ids || !in_array($masterId, $ids, true)) {
            Yii::$app->session->setFlash('danger', 'Не выбран мастер или некорректный набор записей.');
            return $this->redirect(['parent']);
        }

        $stats = ParentMergeService::merge(
            $masterId,
            $ids,
            (array)($post['f'] ?? []),
            (array)($post['keep'] ?? [])
        );

        Yii::$app->session->setFlash('success',
            "Объединение выполнено: перенесено зависимостей — {$stats['moved']}, удалено зависимостей — {$stats['deleted_deps']}, удалено дублей — {$stats['deleted_parents']}.");
        return $this->redirect(['parent']);
    }

}

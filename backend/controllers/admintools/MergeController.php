<?php

namespace backend\controllers\admintools;

use backend\models\admintools\StudentMergeService;
use Yii;
use yii\web\NotFoundHttpException;

class MergeController extends MainController
{
    public $tabMenu = [
        ['label' => 'Дубликаты записей учеников', 'url' => ['/admintools/merge/index']],
    ];

    private function mode(): int
    {
        return (int)(Yii::$app->request->get('mode', StudentMergeService::MODE_FIO));
    }

    public function actionIndex()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        return $this->render('index', [
            'dataProvider' => StudentMergeService::searchDataProvider(),
        ]);
    }

    public function actionView($id)
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $id = (int)$id;
        $mode = $this->mode();
        if (!in_array($mode, [StudentMergeService::MODE_FIO, StudentMergeService::MODE_SERT], true)) {
            throw new NotFoundHttpException('Неизвестный режим поиска.');
        }

        $ids = StudentMergeService::findGroupIds($id, $mode);
        if (!$ids) {
            $alt = $mode === StudentMergeService::MODE_FIO
                ? StudentMergeService::MODE_SERT
                : StudentMergeService::MODE_FIO;
            $ids = StudentMergeService::findGroupIds($id, $alt);
            if ($ids) {
                $mode = $alt;
            }
        }
        if (!$ids) {
            throw new NotFoundHttpException('Дубли не найдены: возможно, запись уже объединена или удалена.');
        }
        return $this->render('view', [
//            'mode' => $mode,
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
}

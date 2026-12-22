<?php
namespace backend\controllers\admintools;

use backend\models\admintools\StudentRestoreService;
use Yii;
use yii\web\NotFoundHttpException;

class DefaultController extends MainController
{
    public $tabMenu = [
        ['label' => 'Восстановление удалённых записей учеников',  'url' => ['/admintools/default/index']],

    ];

    public function actionIndex()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        return $this->render('index', [
            'dataProvider' => StudentRestoreService::deletedDataProvider(),
        ]);
    }

    public function actionView($id)
    {
        $data = StudentRestoreService::getRestoreData((int)$id);
        if ($data === null) {
            throw new NotFoundHttpException('Запись не найдена в истории.');
        }
        return $this->render('view', [
            'id' => (int)$id,
            'data' => $data,
            'existing' => StudentRestoreService::findExisting($data['rows']),
        ]);
    }

    public function actionRestore($id)
    {
        $data = StudentRestoreService::getRestoreData((int)$id);
        if ($data === null) {
            throw new NotFoundHttpException('Запись не найдена в истории.');
        }
        $restored = StudentRestoreService::restore($data['rows']);

        Yii::$app->session->setFlash(
            'success',
            "Восстановлено записей: {$restored}. Ученик #{$id} и все зависимости вернулись с исходными id."
        );
        return $this->redirect(['index']);
    }
}
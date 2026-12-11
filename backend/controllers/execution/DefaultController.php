<?php

namespace backend\controllers\execution;

use common\models\education\ProgressConfirm;
use common\models\education\ProgressConfirmIndiv;
use common\models\execution\ExecutionLoad;
use common\models\execution\ExecutionLoadStudyplan;
use common\models\execution\ExecutionProgress;
use common\models\execution\ExecutionProgressConfirm;
use common\models\execution\ExecutionSchedule;
use common\models\execution\ExecutionScheduleConsult;
use common\models\execution\ExecutionSchoolplanPerform;
use common\models\execution\ExecutionThematic;
use common\models\execution\ProgressAvailable;
use common\models\execution\search\ProgressAvailableSearch;
use Yii;
use yii\base\DynamicModel;
use yii\web\NotFoundHttpException;

/**
 * Class DefaultController
 * @package backend\controllers\execution
 */
class DefaultController extends MainController
{
    /**
     * @return mixed|string|\yii\web\Response
     */
    public function actionIndex()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Расписания на подпись';

        $model_date = $this->modelDate;
        $models = ExecutionSchedule::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('index', compact('model', 'model_date'));
    }

    public function actionConsult()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Расписания на подпись';

        $model_date = $this->modelDate;
        $models = ExecutionScheduleConsult::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('consult', compact('model', 'model_date'));
    }

    public function actionPerform()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль выполнения планов и участия в мероприятиях';

        $model_date = $this->modelDate;
        $models = ExecutionSchoolplanPerform::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('perform', compact(['model', 'model_date']));
    }

    public function actionThematic()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль заполнения индивидуальных планов';

        $model_date = $this->modelDate;
        $models = ExecutionThematic::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('thematic', compact('model', 'model_date'));
    }

   /* public function actionProgress()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль заполнения журналов успеваемости';

        $session = Yii::$app->session;

        $model_date = new DynamicModel(['date_in', 'teachers_id']);
        $model_date->addRule(['date_in'], 'required')
            ->addRule(['date_in'], 'date', ['format' => 'php:m.Y'])
            ->addRule('teachers_id', 'integer');

        if (!($model_date->load(Yii::$app->request->post()) && $model_date->validate())) {
            $mon = date('m');
            $year = date('Y');
            $model_date->date_in = $session->get('_execution_date_in') ?? Yii::$app->formatter->asDate(mktime(0, 0, 0, $mon, 1, $year), 'php:m.Y');
        }
        $session->set('_execution_date_in', $model_date->date_in);

        $models = ExecutionProgress::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('progress', compact('model', 'model_date'));
    }*/

    /* public function actionProgressConfirm()
     {
         $this->view->params['tabMenu'] = $this->tabMenu;
         $this->view->params['breadcrumbs'][] = 'Контроль проверок журналов успеваемости';

         $session = Yii::$app->session;

         $model_date = new DynamicModel(['date_in', 'teachers_id']);
         $model_date->addRule(['date_in'], 'required')
             ->addRule(['date_in'], 'date', ['format' => 'php:m.Y'])
             ->addRule('teachers_id', 'integer');

         if (!($model_date->load(Yii::$app->request->post()) && $model_date->validate())) {
             $mon = date('m');
             $year = date('Y');
             $model_date->date_in = $session->get('_execution_date_in') ?? Yii::$app->formatter->asDate(mktime(0, 0, 0, $mon, 1, $year), 'php:m.Y');
         }
         $session->set('_execution_date_in', $model_date->date_in);

         $models = ExecutionProgressConfirm::getData($model_date);
         $model = $models->getDataTeachers();
         return $this->renderIsAjax('progress-confirm', compact('model', 'model_date'));
     }*/

    public function actionProgress()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль проверок и заполнения журналов успеваемости';

        $session = Yii::$app->session;

        $model_date = new DynamicModel(['date_in', 'teachers_id', 'showOnlyGreen']);
        $model_date->addRule(['date_in'], 'required')
            ->addRule(['date_in'], 'date', ['format' => 'php:m.Y'])
            ->addRule('teachers_id', 'integer')
            ->addRule('disorder_flag', 'integer')
            ->addRule('view_flag', 'integer');

        if (!($model_date->load(Yii::$app->request->post()) && $model_date->validate())) {
            $mon = date('m');
            $year = date('Y');
            $model_date->date_in = $session->get('_execution_date_in') ?? Yii::$app->formatter->asDate(mktime(0, 0, 0, $mon, 1, $year), 'php:m.Y');
            $model_date->teachers_id = $session->get('_execution_teachers_id') ?? [];
            $model_date->view_flag = $session->get('_execution_view_flag') ?? 0;
            $model_date->disorder_flag = $session->get('_execution_disorder_flag') ?? 0;
        }
        $session->set('_execution_date_in', $model_date->date_in);
        $session->set('_execution_teachers_id', $model_date->teachers_id);
        $session->set('_execution_view_flag', $model_date->view_flag);
        $session->set('_execution_disorder_flag', $model_date->disorder_flag);

        $models = ProgressAvailable::getData($model_date);
        $model = $models->getDataTeachers();
        $searchModel = new ProgressAvailableSearch($model['data']);
        $dataProvider = $searchModel->search(Yii::$app->request->get());

        return $this->renderIsAjax('progress-available', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'model' => $model,
            'model_date' => $model_date,
        ]);
    }

    public function actionBulkStatus()
    {
        if (!Yii::$app->request->get('status', [])) {
            throw new NotFoundHttpException("Отсутствует обязательный параметр POST status.");
        }

        $status = Yii::$app->request->get('status', []);
        $ids = $ids_ind = [];
        if (!Yii::$app->request->post('selection', [])) {
            throw new NotFoundHttpException("Отсутствует обязательный параметр POST selection.");
        }
        try {
            foreach (Yii::$app->request->post('selection', []) as $index => $val) {
                $t = explode('||', $val);
                $timestamp_in = $t[0];
                $teachers_id = $t[1];
                $subject_sect_studyplan_id = $t[2];
                $subject_key = $t[3];

                if ($subject_sect_studyplan_id != 0) {
                    $model = ProgressConfirm::find()
                            ->where(['teachers_id' => $teachers_id])
                            ->andWhere(['timestamp_month' => $timestamp_in])
                            ->andWhere(['subject_sect_studyplan_id' => $subject_sect_studyplan_id])
                            ->one() ?? new ProgressConfirm();
                    $model->confirm_status = $status;
                    if ($model->isNewRecord) {
                        $model->teachers_id = $teachers_id;
                        $model->timestamp_month = $timestamp_in;
                        $model->subject_sect_studyplan_id = $subject_sect_studyplan_id;
                        $model->teachers_sign = ProgressConfirm::getLastSigner($teachers_id);
                    }
                    $model->save(false);
                } else {
                    $model = ProgressConfirmIndiv::find()
                            ->where(['teachers_id' => $teachers_id])
                            ->andWhere(['timestamp_month' => $timestamp_in])
                            ->andWhere(['subject_key' => $subject_key])
                            ->one() ?? new ProgressConfirmIndiv();
                    $model->confirm_status = $status;
                    if ($model->isNewRecord) {
                        $model->teachers_id = $teachers_id;
                        $model->timestamp_month = $timestamp_in;
                        $model->subject_key = $subject_key;
                        $model->teachers_sign = ProgressConfirmIndiv::getLastSigner($teachers_id);
                    }
                    $model->save(false);
                }
            }
            Yii::$app->session->setFlash('success', 'Все выбранные журналы успешно обработаны.');
        } catch (\Exception $e) {
            Yii::$app->session->setFlash('error', 'Ошибка пакетной обработки журналов');

        }
        return $this->redirect(Yii::$app->request->referrer);
    }

    public function actionLoad()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль заполнения нагрузки преподавателя';
        $model_date = $this->modelDate;
        $models = ExecutionLoad::getData($model_date);
        $model = $models->getDataTeachers();
        return $this->renderIsAjax('load', compact('model', 'model_date'));
    }

    public function actionLoadStudyplan()
    {
        $this->view->params['tabMenu'] = $this->tabMenu;
        $this->view->params['breadcrumbs'][] = 'Контроль заполнения нагрузки индивидуальных планов';

        $session = Yii::$app->session;
        $model_date = $this->modelDate;
        $model_date->addRule(['bad_flag'], 'boolean')
            ->addRule(['education_cat_id'], 'integer')
            ->addRule(['programm_id'], 'safe');
        if (!($model_date->load(Yii::$app->request->post()) && $model_date->validate())) {
            $model_date->education_cat_id = $session->get('_execution_education_cat_id') ?? false;
            $model_date->programm_id = $session->get('_execution_programm_id') ?? false;
            $model_date->bad_flag = $session->get('_execution_bad_flag') ?? false;
        }
        $session->set('_execution_education_cat_id', $model_date->education_cat_id);
        $session->set('_execution_programm_id', $model_date->programm_id);
        $session->set('_execution_bad_flag', $model_date->bad_flag);

        $models = ExecutionLoadStudyplan::getData($model_date);
        $model = $models->getDataTeachersStudyplan();
        return $this->renderIsAjax('load-studyplan', compact('model', 'model_date'));
    }
}

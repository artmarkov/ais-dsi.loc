<?php
namespace common\models\education\search;

use Yii;
use yii\data\ActiveDataProvider;
use common\models\education\StudyplanSubjectTeachersView;

class StudyplanSubjectTeachersSearch extends StudyplanSubjectTeachersView
{
    public function search($params)
    {
        $query = StudyplanSubjectTeachersView::find();

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'sort' => [
                'defaultOrder' => [
                    'student_fullname' => SORT_ASC,
                    'subject' => SORT_ASC,
                    'teachers_id' => SORT_ASC,
                ],
            ],
            'pagination' => [
                'pageSize' => Yii::$app->request->cookies->getValue('_grid_page_size', 20),
            ],
        ]);

        $this->load($params);
        if (!$this->validate()) {
            return $dataProvider;
        }

        // Фильтр по преподавателю — тривиальный integer, здесь он самый дешёвый.
        // LEFT JOIN-строки без преподавателя (NULL) автоматически отсекаются.
        $query->andFilterWhere([
            'teachers_id' => $this->teachers_id,
            'plan_year' => $this->plan_year,
            'studyplan_id' => $this->studyplan_id,
            'student_id' => $this->student_id,
            'status' => $this->status,
            'status_reason' => $this->status_reason,
            'education_cat_id' => $this->education_cat_id,
        ]);

        $query->andFilterWhere(['like', 'student_fullname', $this->student_fullname])
            ->andFilterWhere(['like', 'sect_name', $this->sect_name])
            ->andFilterWhere(['like', 'subject', $this->subject]);

        return $dataProvider;
    }
}

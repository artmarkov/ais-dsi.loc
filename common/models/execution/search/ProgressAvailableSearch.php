<?php

namespace common\models\execution\search;

use yii\base\Model;

class ProgressAvailableSearch extends Model
{
    public $confirm_status;
    public $data;

    public function __construct($data)
    {
        $this->data = $data;
        parent::__construct();
    }

    public function rules()
    {
        return [
            [['confirm_status'], 'integer'],
        ];
    }

    /**
     * @param array $params Параметры запроса (GET)
     * @return \yii\data\ArrayDataProvider
     */
    public function search($params)
    {

        $this->load($params);
        if (!$this->validate()) {
            // Если валидация не прошла, возвращаем все данные
            return $this->getDataProvider($this->data);
        }
        // Применяем фильтры
        $filtered = array_filter($this->data, function ($row) {
            if ($this->confirm_status && (int)$row['confirm_status'] !== (int)$this->confirm_status) {
                return false;
            }
            return true;
        });
        return $this->getDataProvider(array_values($filtered));
    }

    protected function getDataProvider($data)
    {
        return new \yii\data\ArrayDataProvider([
            'allModels' => $data,
            'sort' => [
                'attributes' => ['teachers_id', 'subject', 'confirm_status', 'teachers_sign']
            ],
            'pagination' => [
                'pageSize' => 50,
            ],
        ]);
    }
}
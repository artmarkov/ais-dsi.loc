<?php

namespace artsoft\helpers;

use yii\helpers\ArrayHelper;

/**
 * Class RefBook
 * @package artsoft\helpers
 *
 * add migration
 *
 * $this->createTable('refbooks', [
 * 'name' => $this->string(50)->notNull(),
 * 'table_name' => $this->string(30)->notNull(),
 * 'key_field' => $this->string(30)->notNull(),
 * 'value_field' => $this->string(30)->notNull(),
 * 'sort_field' => $this->string(30)->notNull(),
 * 'ref_field' => $this->string(30),
 * 'group_field' => $this->string(30),
 * 'note' => $this->string(100)
 * ]);
 * $this->addPrimaryKey('refbooks_pkey', 'refbooks', 'name');
 *
 * usage
 *
 * RefBook::find('teachers_fio')->getList();
 * RefBook::find('teachers_fio')->getValue($id);
 */
class RefBook
{
    protected $name;
    protected $refId;
    protected $grouping;
    protected $ref;
    protected $query;
    protected $list;

    /**
     * Возвращает экземпляр справочника
     * @param string $name имя справочника
     * @param string $refId опциональное значение для зависимого справочника
     * @param bool $grouping атрибут группировки
     * @return RefBook
     * @throws RuntimeException
     */
    public static function find($name, $refId = null, $grouping = false)
    {
        return new self($name, $refId, $grouping);
    }

    /**
     * @param $name
     * @param null $refId
     * @param bool $grouping
     * @throws RuntimeException
     */
    public function __construct($name, $refId = null, $grouping = false)
    {
        $this->name = $name;
        $this->refId = $refId;
        $this->grouping = $grouping;
        $this->ref = $this->findRef();
        $this->query = $this->load();
    }

    public function getList($ids = null)
    {
        if($ids != null){
            $this->query = $this->query->where([$this->ref['key_field'] => $ids]);
        }
        $this->query = $this->query->orderBy($this->ref['sort_field'])->all();
        $this->list = ArrayHelper::map($this->query, $this->ref['key_field'], $this->ref['value_field'], $this->grouping ? $this->ref['group_field'] : null);

        return $this->list;
    }

    public function keyExists($key)
    {
        return array_key_exists($key, $this->list);
    }

    public function lookupKey($value)
    {
        return array_search($value, $this->list);
    }

    public function getValue($key)
    {
        $value = $this->query->select($this->ref['value_field'])->andWhere([$this->ref['key_field'] => $key])->scalar();

        return $value ?? null;
        /*if (!$this->keyExists($key)) {
            return null; //throw new Exception('key not found: key='.$key);
        }
        return $this->list[$key];*/
    }

    /**
     * @throws RuntimeException
     */
    protected function load()
    {
        $query = (new \yii\db\Query)->from($this->ref['table_name']);
        if ($this->ref['ref_field'] && $this->refId) {
            $query->where([$this->ref['ref_field'] => $this->refId]);
        }
        return $query;
    }

    protected function findRef()
    {
        $r = (new \yii\db\Query)->from('refbooks')->where(['name' => $this->name])->one();
        if (false === $r) {
            throw new \RuntimeException('refbook "' . $this->name . '" was not found');
        }
        return $r;
    }

    /**
     * @param $str |array Строка со значениями для массива
     * @param string $delimeter разделитель
     * @param bool $emptyValue
     * @param string $emptyValueName
     * @return array
     */
    public static function makeList($str, $delimeter = ';', $emptyValue = false, $emptyValueName = '- не указано -')
    {
        $str = is_array($str) ? implode($delimeter, $str) : $str;
        $list = array_map('trim', explode($delimeter, $str));
        return ($emptyValue ? ['' => $emptyValueName] : []) + array_combine($list, $list);
    }
}
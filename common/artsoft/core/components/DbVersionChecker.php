<?php

namespace artsoft\components;

use Yii;

class DbVersionChecker
{
    private const CACHE_KEY = 'db_actual';
    private const CACHE_TTL = 600; // 10 минут

    /**
     * Актуальна ли база на тесте (проверка маркера dump_info не чаще раза в 10 минут).
     * На проде всегда true.
     */
    public static function getDumpTimestamp()
    {
        if (env('YII_ENV') === 'prod') {
            return true;
        }

        return Yii::$app->cache->getOrSet(self::CACHE_KEY, function () {
            try {
                $ts = Yii::$app->db->createCommand(
                    "SELECT created_at FROM dump_info WHERE id = 1"
                )->queryScalar();

                return $ts ? (int)$ts : null;
            } catch (\yii\db\Exception $e) {
                return null; // таблицы нет — restore не отработал
            }
        }, self::CACHE_TTL);
    }
}

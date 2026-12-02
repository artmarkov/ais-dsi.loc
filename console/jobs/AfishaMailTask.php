<?php

namespace console\jobs;

use artsoft\helpers\ArtHelper;
use common\models\schoolplan\Schoolplan;
use common\models\user\UserCommon;
use Yii;

/**
 * Class BirthdayTask.
 */
class AfishaMailTask extends \yii\base\BaseObject implements \yii\queue\JobInterface
{
    public function execute($queue)
    {
        $timestamp = time(); // текущая метка
        $period = 86400*30; // 30 суток

        $models = Schoolplan::find()->where(
            ['AND',
                ['afisha_available_flag' => true],
                ['AND',
                    ['<', 'datetime_in', $timestamp + $period],
                    ['>', 'datetime_in', $timestamp],
                ],
            ])->orderBy('datetime_in')
            ->all();

        $mails_array = explode(',', Yii::$app->settings->get('mailing.afisha_mailing', ''));
        $mails_array = array_map('trim', $mails_array);
//        array_unshift($mails_array, Yii::$app->params['adminEmail']);

        if ($models) {
            $textBody = 'Мероприятия, к которым требуется создание афиши и программы (на 30 дней)' . PHP_EOL;
            $htmlBody = '<p><b>Мероприятия, к которым требуется создание афиши и программы </b>(на 30 дней) ' . '</p>';
            foreach ($models as $item => $model) {
                if ($model->getFilesCount() == 0) {
                    $textBody .= strip_tags(sprintf('#%06d', $model['id'])) . ': ' . strip_tags($model['datetime_in']) . ' - ' . strip_tags($model['title']) . PHP_EOL;
                    $htmlBody .= '<p><b>' . strip_tags(sprintf('#%06d', $model['id'])) . ': ' . strip_tags($model['datetime_in']) . '</b> - ' . strip_tags($model['title']) . '</p>';
                }
            }
            $textBody .= '--------------------------' . PHP_EOL;
            $textBody .= 'Сообщение создано автоматически. Отвечать на него не нужно.';
            $htmlBody .= '<hr>';
            $htmlBody .= '<p>Сообщение создано автоматически. Отвечать на него не нужно.</p>';

            return Yii::$app->mailqueue->compose()
                ->setFrom([Yii::$app->params['adminEmail'] => Yii::$app->name])
                ->setTo($mails_array)
                ->setSubject('Сообщение с сайта ' . Yii::$app->name)
                ->setTextBody($textBody)
                ->setHtmlBody($htmlBody)
                ->queue();
        }
    }

}

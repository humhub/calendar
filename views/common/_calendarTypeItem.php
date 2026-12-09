<?php
/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2017 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 *
 */

use humhub\modules\admin\permissions\ManageSettings;
use humhub\widgets\bootstrap\Badge;
use humhub\widgets\modal\ModalButton;
use yii\helpers\Html;

/* @var $editUrl string */
/* @var $deleteUrl string */
/* @var $title string */
/* @var $isSpaceGlobal */
/* @var $color */
/* @var $disabled */
?>
<div class="input-group mt-2">
    <span class="input-group-text">
        <i style="display:inline-block;width:16px;height:16px;background-color: <?= Html::encode($color)?>"></i>
    </span>
    <span class="input-group-text flex-fill">
        <?= Html::encode($title) ?>
        <?php if ($disabled) : ?>
            <?= Badge::warning(Yii::t('CalendarModule.base', 'disabled')) ?>
        <?php endif; ?>
        <?php if ($isSpaceGlobal) : ?>
            <?= Badge::info(Yii::t('CalendarModule.base', 'global')) ?>
        <?php endif; ?>
    </span>
    <?php if (!$isSpaceGlobal || Yii::$app->user->can([ManageSettings::class])) : ?>
    <span class="input-group-text">
        <?= ModalButton::primary()
            ->load($editUrl)
            ->icon('pencil')
            ->options(['aria-label' => Yii::t('base', 'Edit')])
            ->sm() ?>
        <?php if (!empty($deleteUrl)) : ?>
            <?= ModalButton::danger()
                ->post($deleteUrl)
                ->confirm(
                    Yii::t('CalendarModule.config', '<strong>Confirm</strong> Deletion'),
                    Yii::t('CalendarModule.config', 'Do you really want to delte this event type?'),
                    Yii::t('CalendarModule.config', 'Delete'),
                )
                ->icon('times')
                ->options(['aria-label' => Yii::t('CalendarModule.config', 'Delete')])
                ->sm()
                ->cssClass('ms-2') ?>
        <?php endif ?>
    </span>
    <?php endif; ?>
</div>

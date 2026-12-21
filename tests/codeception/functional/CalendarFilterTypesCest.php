<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace calendar\functional;

use calendar\FunctionalTester;
use humhub\modules\calendar\models\CalendarEntryType;
use humhub\modules\space\models\Space;

class CalendarFilterTypesCest
{
    public function testTypesFilterIsHiddenWithoutTypesForSpace(FunctionalTester $I)
    {
        $I->wantTo('make sure the event types filter is hidden when no type is available in the space');
        $I->amAdmin();
        $I->enableModule(1, 'calendar');

        $I->amGoingTo('create an event type in another space');
        $this->createType($I, 'Other Space Type', Space::findOne(['id' => 2]));

        $I->amOnSpace1('/calendar/view/index');
        $I->seeElement('.calendar-filter-bar');
        $I->dontSeeElement('.calendar-filter-types');
    }

    public function testTypesFilterShowsGlobalTypesInSpace(FunctionalTester $I)
    {
        $I->wantTo('make sure the event types filter is shown in a space that only uses global types');
        $I->amAdmin();
        $I->enableModule(1, 'calendar');

        $I->amGoingTo('create a global event type');
        $this->createType($I, 'Global Type');

        $I->amOnSpace1('/calendar/view/index');
        $I->seeElement('.calendar-filter-types');

        $I->amGoingTo('search the global type in the event types filter of the space');
        $I->amOnSpace1('/calendar/view/find-filter-types', ['keyword' => 'Global']);
        $I->seeResponseContains('Global Type');
    }

    private function createType(FunctionalTester $I, string $name, ?Space $space = null): CalendarEntryType
    {
        $type = new CalendarEntryType($space);
        $type->name = $name;
        $type->color = '#6fdbe8';
        $I->assertTrue($type->save());

        return $type;
    }
}

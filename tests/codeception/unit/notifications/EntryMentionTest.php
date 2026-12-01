<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\calendar\tests\codeception\unit\notifications;

use calendar\RecurrenceUnitTest;
use DateTime;
use humhub\modules\calendar\helpers\CalendarUtils;
use humhub\modules\calendar\helpers\RecurrenceHelper;
use humhub\modules\calendar\interfaces\recurrence\RecurrenceFormModel;
use humhub\modules\calendar\models\CalendarEntry;
use humhub\modules\calendar\models\forms\CalendarEntryForm;
use humhub\modules\calendar\models\participation\CalendarEntryParticipation;
use humhub\modules\content\models\Content;
use humhub\modules\content\notifications\ContentCreatedNotification;
use humhub\modules\notification\models\Notification;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use humhub\modules\user\notifications\MentionedNotification;
use Recurr\Frequency;

/**
 * The rich text of an entry is processed while the entry is saved, so a follower who is mentioned in a new entry
 * gets the mention only, not the "created" notification on top, and a generated recurrence does not mention again.
 */
class EntryMentionTest extends RecurrenceUnitTest
{
    private function mention(): string
    {
        return '[](mention:' . User::findOne(['id' => 1])->guid . ') please have a look';
    }

    private function createSpaceEntry(array $attributes): CalendarEntry
    {
        $start = (new DateTime())->modify('+1 day');
        $end = (clone $start)->modify('+1 hour');

        $entry = new CalendarEntry();
        $entry->title = 'Entry with a mention';
        $entry->all_day = 0;
        $entry->start_datetime = $start->format(CalendarUtils::DB_DATE_FORMAT);
        $entry->end_datetime = $end->format(CalendarUtils::DB_DATE_FORMAT);
        $entry->content->visibility = Content::VISIBILITY_PUBLIC;
        $entry->content->container = Space::findOne(['id' => 2]);
        $entry->setAttributes($attributes);

        $this->assertTrue($entry->save());

        return $entry;
    }

    private function countMentions(): int
    {
        return (int) Notification::find()
            ->where(['class' => MentionedNotification::class, 'user_id' => 1])
            ->count();
    }

    public function testMentionInTheDescriptionSendsTheMentionOnly()
    {
        $this->becomeUser('User2');

        // Admin follows Space 2 and is mentioned
        $entry = $this->createSpaceEntry(['description' => $this->mention()]);

        $this->assertEqualsNotificationCount(1, MentionedNotification::class, $entry, null, 1);
        $this->assertHasNoNotification(ContentCreatedNotification::class, $entry, null, 1);
    }

    public function testMentionInTheParticipationInfoSendsTheMentionOnly()
    {
        $this->becomeUser('User2');

        $entry = $this->createSpaceEntry(['participant_info' => $this->mention()]);

        $this->assertEqualsNotificationCount(1, MentionedNotification::class, $entry, null, 1);
        $this->assertHasNoNotification(ContentCreatedNotification::class, $entry, null, 1);
    }

    public function testFollowerWithoutMentionGetsTheCreatedNotification()
    {
        $this->becomeUser('User2');

        $entry = $this->createSpaceEntry(['description' => 'Nobody is mentioned']);

        $this->assertHasNoNotification(MentionedNotification::class, $entry, null, 1);
        $this->assertEqualsNotificationCount(1, ContentCreatedNotification::class, $entry, null, 1);
    }

    public function testGeneratedRecurrencesDoNotMentionAgain()
    {
        $this->becomeUser('User2');
        $space = Space::findOne(['id' => 2]);

        $this->rootEvent = $this->createEntry($this->getEntryDate(), 1, 'Recurrent Event', $space);
        $this->setDefaults($this->rootEvent, self::DEFAULT_RRULE);
        $this->rootEvent->description = $this->mention();
        $this->assertTrue($this->rootEvent->save());

        $this->assertSame(1, $this->countMentions());

        $recurrences = $this->expand(true);

        $this->assertNotEmpty($recurrences);
        $this->assertTrue(RecurrenceHelper::isRecurrentInstance($recurrences[0]));
        $this->assertSame(1, $this->countMentions());
    }

    public function testRecurrenceWithATextOfItsOwnIsProcessed()
    {
        $this->becomeUser('User2');
        $space = Space::findOne(['id' => 2]);

        $this->rootEvent = $this->createEntry($this->getEntryDate(), 1, 'Recurrent Event', $space);
        $this->setDefaults($this->rootEvent, self::DEFAULT_RRULE);
        $this->assertTrue($this->rootEvent->save());

        $recurrences = $this->expand(true);
        $this->assertSame(0, $this->countMentions());

        $recurrence = $recurrences[0];
        $recurrence->description = $this->mention();
        $this->assertTrue($recurrence->save());

        $this->assertSame(1, $this->countMentions());
    }

    /**
     * @param int[] $before the ids of the notifications that existed before
     * @return Notification[]
     */
    private function notificationsSince(array $before): array
    {
        return Notification::find()->where(['NOT IN', 'id', $before])->all();
    }

    /**
     * The mention added while editing is notified once, and nothing else is sent.
     */
    public function testMentionAddedWhileEditingIsNotifiedOnce()
    {
        $this->becomeUser('User2');

        $entry = $this->createSpaceEntry(['description' => 'Nobody is mentioned']);
        $this->assertHasNoNotification(MentionedNotification::class, $entry, null, 1);

        $before = Notification::find()->select('id')->column();

        $entry->description = $this->mention();
        $this->assertTrue($entry->save());

        $new = $this->notificationsSince($before);
        $this->assertCount(1, $new);
        $this->assertSame(MentionedNotification::class, $new[0]->class);
        $this->assertEquals(1, $new[0]->user_id);

        // Saving the same text again does not notify again
        $this->assertTrue($entry->save());
        $this->assertCount(1, $this->notificationsSince($before));
    }

    /**
     * Editing all events of a series with persisted instances: the mention is notified once, the instances that
     * are synchronized with the new text of the root do not notify again.
     */
    public function testMentionAddedToASeriesWithPersistedInstancesIsNotifiedOnce()
    {
        $this->becomeUser('User2');
        $space = Space::findOne(['id' => 2]);

        $this->rootEvent = $this->createEntry($this->getEntryDate(), 1, 'Recurrent Event', $space);
        $this->setDefaults($this->rootEvent, self::DEFAULT_RRULE);
        $this->rootEvent->description = 'Nobody is mentioned';
        $this->assertTrue($this->rootEvent->save());

        $recurrences = $this->expand(true);
        $this->assertNotEmpty($recurrences);
        $this->assertSame(0, $this->countMentions());

        $before = Notification::find()->select('id')->column();

        $form = new CalendarEntryForm(['entry' => $this->rootEvent]);
        $this->assertTrue($form->load([
            'CalendarEntry' => [
                'title' => 'Recurrent Event',
                'description' => $this->mention(),
                'participation_mode' => CalendarEntryParticipation::PARTICIPATION_MODE_ALL,
            ],
            'CalendarEntryForm' => [
                'is_public' => '1',
                'all_day' => '1',
                'start_date' => '12/1/19',
                'end_date' => '12/1/19',
                'recurring' => 1,
            ],
            'RecurrenceFormModel' => [
                'recurrenceEditMode' => RecurrenceFormModel::EDIT_MODE_ALL,
                'frequency' => Frequency::DAILY,
                'interval' => 1,
            ],
        ]));
        $this->assertTrue($form->save());

        // The instances still exist and carry the new text of the root
        $instance = CalendarEntry::findOne(['id' => $recurrences[0]->id]);
        $this->assertNotNull($instance);
        $this->assertSame($this->mention(), $instance->description);

        $new = $this->notificationsSince($before);
        $this->assertCount(1, $new);
        $this->assertSame(MentionedNotification::class, $new[0]->class);
        $this->assertEquals(1, $new[0]->user_id);
    }
}

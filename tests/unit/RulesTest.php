<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Enums\Position;
use ContentReactor\FabMenu\Models\{
	Appearance,
	Button,
	Rules,
};

test('shows a group everywhere, to everyone, at any time by default', function () {
	$rules = new Rules();

	expect($rules->validate())->toBeTrue()
		->and($rules->devices)->toBe('all')
		->and($rules->audience)->toBe('everyone')
		->and($rules->userGroups)->toBe([])
		->and($rules->uriMode)->toBe('all')
		->and($rules->uris)->toBe([])
		->and($rules->isDeferred())->toBeFalse();
});

test('hides a group again above its scroll distance unless told to keep it', function () {
	$rules = new Rules();

	expect($rules->hideOnScrollBack)->toBeTrue();

	// The lightswitch posts a blank when it's off
	$rules->setAttributes(['scrollPercent' => '25', 'hideOnScrollBack' => '']);

	expect($rules->hideOnScrollBack)->toBeFalse()
		->and($rules->validate())->toBeTrue()
		->and($rules->toStorage()['hideOnScrollBack'])->toBeFalse();
});

test('reads user groups from checkboxes', function () {
	$sales = '0f5d2c1e-7a3b-4c9d-8e1f-2a3b4c5d6e7f';
	$support = '9a8b7c6d-5e4f-4a3b-9c2d-1e0f9a8b7c6d';
	$rules = new Rules();
	$rules->setAttributes(['audience' => 'loggedIn', 'userGroups' => [$sales, '', $support, $sales]]);

	expect($rules->userGroups)->toBe([$sales, $support])
		->and($rules->validate())->toBeTrue();

	// The hidden field that is all a form posts when no box is ticked
	$rules->setAttributes(['userGroups' => '']);

	expect($rules->userGroups)->toBe([])
		->and($rules->validate())->toBeTrue();
});

test('refuses user groups that aren’t UIDs', function () {
	$rules = new Rules();
	$rules->setAttributes(['userGroups' => ['editors', '12']]);

	expect($rules->validate())->toBeFalse()
		->and($rules->hasErrors('userGroups'))->toBeTrue();
});

test('reads page patterns from the lines of a textarea', function () {
	$rules = new Rules();
	$rules->setAttributes(['uris' => "contact\r\n /blog/* \n\n/\nContact/\ncontact"]);

	// No surrounding slashes or blank lines, the homepage as a slash, and nothing twice
	expect($rules->uris)->toBe(['contact', 'blog/*', '/', 'Contact']);
});

test('reads the days of the week from checkboxes', function () {
	$rules = new Rules();
	$rules->setAttributes(['days' => ['7', '1', '1', '3']]);

	expect($rules->days)->toBe([1, 3, 7]);

	// The hidden field that is all a form posts when no box is ticked
	$rules->setAttributes(['days' => '']);

	expect($rules->days)->toBe([]);
});

test('reads dates from the control panel’s date and time fields', function () {
	$rules = new Rules();
	$rules->setAttributes([
		'startDate' => ['date' => '2026-12-24', 'time' => '08:30', 'timezone' => 'Europe/Vienna'],
		'endDate' => ['date' => '', 'time' => ''],
	]);

	expect($rules->startDate->getTimestamp())->toBe((new DateTime('2026-12-24 08:30', new DateTimeZone('Europe/Vienna')))->getTimestamp())
		->and($rules->endDate)->toBeNull();
});

test('drops the seconds browsers add to times', function () {
	$rules = new Rules();
	$rules->setAttributes(['timeFrom' => '08:30:00', 'timeTo' => ' 17:45 ']);

	expect($rules->timeFrom)->toBe('08:30')
		->and($rules->timeTo)->toBe('17:45')
		->and($rules->validate())->toBeTrue();
});

test('refuses times that aren’t times of day', function (string $time) {
	$rules = new Rules();
	$rules->setAttributes(['timeFrom' => $time]);

	expect($rules->validate())->toBeFalse()
		->and($rules->getFirstError('timeFrom'))->toBe('From must be a time of day, like 09:00.');
})->with(['9', '25:00', '12:60', 'noon']);

test('refuses hours without a time to start or end at', function () {
	$rules = new Rules();
	$rules->setAttributes(['timeFrom' => '', 'timeTo' => '']);

	expect($rules->validate())->toBeFalse()
		->and($rules->getFirstError('timeFrom'))->toBe('From cannot be blank.')
		->and($rules->getFirstError('timeTo'))->toBe('Until cannot be blank.');
});

test('asks for pages when only some pages get the group', function (string $mode) {
	$rules = new Rules();
	$rules->setAttributes(['uriMode' => $mode, 'uris' => " \n "]);

	expect($rules->validate())->toBeFalse()
		->and($rules->getFirstError('uris'))->toBe('List at least one page.');

	$rules->setAttributes(['uris' => 'contact']);

	expect($rules->validate())->toBeTrue();
})->with(['include', 'exclude']);

test('asks for a day when the group keeps hours', function () {
	$rules = new Rules();
	$rules->setAttributes(['scheduled' => '1', 'days' => '']);

	expect($rules->validate())->toBeFalse()
		->and($rules->getFirstError('days'))->toBe('Pick at least one day.');

	// Days don't matter to a group that doesn't keep hours
	$rules->setAttributes(['scheduled' => '']);

	expect($rules->validate())->toBeTrue();
});

test('refuses days no week has', function () {
	$rules = new Rules();
	$rules->setAttributes(['days' => ['0', '8']]);

	expect($rules->validate())->toBeFalse()
		->and($rules->hasErrors('days'))->toBeTrue();
});

test('refuses a date range that ends before it starts', function () {
	$rules = new Rules();
	$rules->setAttributes([
		'startDate' => new DateTime('2026-06-02'),
		'endDate' => new DateTime('2026-06-01'),
	]);

	expect($rules->validate())->toBeFalse()
		->and($rules->getFirstError('endDate'))->toBe('The end has to come after the start.');
});

test('refuses rule values that aren’t on offer', function (string $attribute, mixed $value) {
	$rules = new Rules();
	$rules->setAttributes([$attribute => $value]);

	expect($rules->validate())->toBeFalse()
		->and($rules->hasErrors($attribute))->toBeTrue();
})->with([
	['devices', 'watch'],
	['audience', 'admins'],
	['uriMode', 'regex'],
	['delay', '-1'],
	['delay', '3601'],
	['scrollPercent', '101'],
]);

test('counts blank numbers as zero', function () {
	$rules = new Rules();
	$rules->setAttributes(['delay' => '', 'scrollPercent' => '']);

	expect($rules->delay)->toBe(0)
		->and($rules->scrollPercent)->toBe(0)
		->and($rules->validate())->toBeTrue();
});

test('waits for the browser when there is a delay, a scroll distance or hours to keep', function (array $values) {
	$rules = new Rules();
	$rules->setAttributes($values);

	expect($rules->isDeferred())->toBeTrue();
})->with([
	[['delay' => 2]],
	[['scrollPercent' => 30]],
	[['scheduled' => true]],
]);

test('stores dates with their time zone', function () {
	$rules = new Rules();
	$rules->setAttributes(['startDate' => new DateTime('2026-12-24 08:30', new DateTimeZone('Europe/Vienna'))]);

	$stored = $rules->toStorage();

	expect($stored['startDate'])->toBe('2026-12-24T08:30:00+01:00')
		->and($stored['endDate'])->toBeNull()
		->and((new Rules($stored))->startDate->getTimestamp())->toBe($rules->startDate->getTimestamp());
});

test('takes colors the way the control panel posts them', function (string $posted, string $stored) {
	$appearance = new Appearance();
	$appearance->setAttributes(['backgroundColor' => $posted]);

	expect($appearance->backgroundColor)->toBe($stored)
		->and($appearance->validate())->toBeTrue();
})->with([
	['128c7e', '#128c7e'],
	['#128C7E', '#128c7e'],
	['fff', '#ffffff'],
	[' #000 ', '#000000'],
]);

test('refuses colors that aren’t colors, and groups without one', function (string $posted) {
	$appearance = new Appearance();
	$appearance->setAttributes(['backgroundColor' => $posted]);

	expect($appearance->validate())->toBeFalse()
		->and($appearance->hasErrors('backgroundColor'))->toBeTrue();
})->with(['', 'blue', '12345', 'url(javascript:alert(1))', 'red;position:static']);

test('lets a button go without colors of its own', function () {
	$button = new Button();
	$button->populate(['type' => 'phone', 'value' => '+43 1 234', 'backgroundColor' => '', 'iconColor' => 'fff']);

	expect($button->validate())->toBeTrue()
		->and($button->backgroundColor)->toBe('')
		->and($button->iconColor)->toBe('#ffffff');
});

test('refuses appearance values that aren’t on offer', function (string $attribute, mixed $value) {
	$appearance = new Appearance();
	$appearance->setAttributes([$attribute => $value]);

	expect($appearance->validate())->toBeFalse()
		->and($appearance->hasErrors($attribute))->toBeTrue();
})->with([
	['position', 'center'],
	// What the sides were called before they were just the sides
	['position', 'middle-left'],
	['layout', 'carousel'],
	['trigger', 'focus'],
	['direction', 'diagonal'],
	['size', 'huge'],
	['shape', 'star'],
	['labelMode', 'sometimes'],
	['animation', 'spin'],
	['offsetX', '-5'],
	['offsetY', '5000'],
	['zIndex', '-1'],
	['triggerIcon', 'unicorn'],
]);

test('sizes and shapes buttons by name', function () {
	$sizes = [];
	$shapes = [];

	foreach (['small', 'medium', 'large'] as $size) {
		$sizes[$size] = (new Appearance(['size' => $size]))->getButtonSize();
	}

	foreach (['circle', 'rounded', 'square'] as $shape) {
		$shapes[$shape] = (new Appearance(['shape' => $shape]))->getRadius();
	}

	// Never smaller than a finger: 44 pixels is the smallest target the accessibility guidelines ask for
	expect($sizes)->toBe(['small' => 44, 'medium' => 56, 'large' => 68])
		// A square is a square: the rounded one is there for corners that aren't sharp
		->and($shapes)->toBe(['circle' => '50%', 'rounded' => '28%', 'square' => '0']);
});

test('gives square buttons square labels', function () {
	$labels = [];

	foreach (['circle', 'rounded', 'square', 'star'] as $shape) {
		$labels[$shape] = (new Appearance(['shape' => $shape]))->getLabelRadius();
	}

	expect($labels)->toBe(['circle' => '6px', 'rounded' => '6px', 'square' => '0', 'star' => '6px']);
});

test('sits in a corner or in the middle of a side', function () {
	expect(Position::values())->toBe(['bottom-right', 'bottom', 'bottom-left', 'right', 'left', 'top-right', 'top', 'top-left'])
		->and(Position::options())->toBe([
			'bottom-right' => 'Bottom right',
			'bottom' => 'Bottom',
			'bottom-left' => 'Bottom left',
			'right' => 'Right',
			'left' => 'Left',
			'top-right' => 'Top right',
			'top' => 'Top',
			'top-left' => 'Top left',
		]);

	foreach (Position::values() as $position) {
		$appearance = new Appearance(['position' => $position]);

		expect($appearance->validate())->toBeTrue()
			->and($appearance->getPosition()->value)->toBe($position);
	}
});

test('knows which positions have no use for a distance', function () {
	$centered = array_filter(Position::cases(), fn(Position $position) => $position->isCentered());
	$middle = array_filter(Position::cases(), fn(Position $position) => $position->isMiddle());

	// Between the sides there is no side to keep a distance from, and halfway down no top or bottom
	expect(array_column($centered, 'value'))->toBe(['bottom', 'top'])
		->and(array_column($middle, 'value'))->toBe(['right', 'left']);
});

test('keeps only its own action’s options from what the edit screen posts', function () {
	$button = new Button();
	$button->populate([
		'type' => 'email',
		'value' => ' hello@example.com ',
		'label' => 'Write',
		'enabled' => '',
		'id' => '55',
		'groupId' => '7',
		'options' => [
			'email' => ['subject' => ' Hello ', 'body' => "Hi\n", 'rogue' => 'x'],
			'url' => ['newTab' => '1'],
		],
	]);

	expect($button->options)->toBe(['subject' => 'Hello', 'body' => 'Hi'])
		->and($button->enabled)->toBeFalse()
		// Which button this is, and whose, isn't for a form to say
		->and($button->id)->toBeNull()
		->and($button->groupId)->toBeNull()
		->and($button->validate())->toBeTrue()
		->and($button->value)->toBe('hello@example.com');
});

test('starts a button that was given another action on that action’s defaults', function () {
	$button = new Button();
	$button->populate(['type' => 'url', 'value' => 'contact', 'options' => ['email' => ['subject' => 'Hello']]]);

	expect($button->options)->toBe([])
		->and($button->getOption('newTab'))->toBeFalse();
});

test('ignores posted values that aren’t the text a field holds', function () {
	$button = new Button();
	$button->populate(['type' => ['url'], 'value' => ['a' => 'b'], 'label' => ['x'], 'options' => 'nope']);

	expect($button->type)->toBe('url')
		->and($button->value)->toBe('')
		->and($button->label)->toBe('')
		->and($button->options)->toBe([]);
});

test('names a button after its action until it has a label', function () {
	expect((new Button(['type' => 'phone']))->getDisplayLabel())->toBe('Phone call')
		->and((new Button(['type' => 'phone', 'label' => 'Call us']))->getDisplayLabel())->toBe('Call us');
});

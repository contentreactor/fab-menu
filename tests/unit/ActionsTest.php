<?php
declare(strict_types=1);

use ContentReactor\FabMenu\Actions\{
	Action,
	ActionInterface,
};
use ContentReactor\FabMenu\Events\RegisterActionsEvent;
use ContentReactor\FabMenu\Models\Button;
use ContentReactor\FabMenu\Services\Actions;
use craft\helpers\UrlHelper;
use yii\base\{
	Event,
	InvalidConfigException,
};

/**
 * @param array<string, mixed> $options
 */
function button(string $type, string $value = '', array $options = []): Button
{
	return new Button(['type' => $type, 'value' => $value, 'options' => $options]);
}

test('comes with actions for links, contact channels and the page itself', function () {
	expect(array_keys(plugin()->getActions()->getAllActions()))->toBe([
		'url', 'phone', 'email', 'sms', 'whatsapp', 'telegram', 'messenger', 'backToTop', 'share', 'copy', 'print',
	]);
});

test('lists the actions by category, for the select on the edit screen', function () {
	$categories = plugin()->getActions()->getActionsByCategory();

	expect(array_keys($categories))->toBe(['Links', 'Contact', 'Page'])
		->and(array_keys($categories['Links']))->toBe(['url'])
		->and(array_keys($categories['Contact']))->toBe(['phone', 'email', 'sms', 'whatsapp', 'telegram', 'messenger'])
		->and(array_keys($categories['Page']))->toBe(['backToTop', 'share', 'copy', 'print']);
});

test('gives every action a name and an icon that exists', function () {
	foreach (plugin()->getActions()->getAllActions() as $handle => $action) {
		expect($action->handle())->toBe($handle)
			->and($action->name())->not->toBe('')
			->and(plugin()->getIcons()->hasIcon($action->icon()))->toBeTrue("The “{$action->icon()}” icon of “{$handle}” doesn’t exist.");
	}
});

test('has buttons without a label say what pressing them does', function () {
	$labels = array_map(
		static fn(string $type): string => (new Button(['type' => $type]))->getDisplayLabel(),
		array_keys(plugin()->getActions()->getAllActions()),
	);

	// The names of the ones that say it already, like “Back to top”, are their labels too
	expect($labels)->toBe([
		'Open the link', 'Call', 'Send an email', 'Send a text message', 'Chat on WhatsApp', 'Chat on Telegram',
		'Chat on Messenger', 'Back to top', 'Share this page', 'Copy to clipboard', 'Print this page',
	]);
});

test('says the default labels in the site’s language', function () {
	$language = Craft::$app->language;
	Craft::$app->language = 'de';

	try {
		expect((new Button(['type' => 'email']))->getDisplayLabel())->toBe('E-Mail schreiben')
			->and((new Button(['type' => 'phone']))->getDisplayLabel())->toBe('Anrufen');
	} finally {
		Craft::$app->language = $language;
	}
});

test('names a button after an action that only implements the interface', function () {
	$pickup = new class implements ActionInterface {
		public function handle(): string
		{
			return 'pickup';
		}

		public function name(): string
		{
			return 'Order for pickup';
		}

		public function category(): string
		{
			return 'Shop';
		}

		public function icon(): string
		{
			return 'cart';
		}

		public function valueField(): ?array
		{
			return null;
		}

		public function optionFields(): array
		{
			return [];
		}

		public function validate(Button $button): void
		{
		}

		public function url(Button $button): ?string
		{
			return '/pickup';
		}

		public function attributes(Button $button): array
		{
			return [];
		}
	};

	Event::on(Actions::class, Actions::EVENT_REGISTER_ACTIONS, function (RegisterActionsEvent $event) use ($pickup): void {
		$event->actions[] = $pickup;
	});

	expect((new Button(['type' => 'pickup']))->getDisplayLabel())->toBe('Order for pickup');
});

test('links to full URLs as they are', function (string $value) {
	expect(button('url', $value)->getUrl())->toBe($value);
})->with([
	'https://example.com/pricing?plan=pro#faq',
	'http://example.com',
	'mailto:hello@example.com',
	'tel:+4312345678',
	'#contact',
	'?page=2',
	'/absolute/path',
	'//cdn.example.com/file.pdf',
]);

test('links to paths on the current site', function () {
	expect(button('url', 'contact')->getUrl())->toBe(UrlHelper::siteUrl('contact'))
		->and(button('url', '  blog/post  ')->getUrl())->toBe(UrlHelper::siteUrl('blog/post'));
});

test('resolves environment variables and aliases in links', function () {
	Craft::setAlias('@shop', 'https://shop.example.com');

	expect(button('url', '@shop/cart')->getUrl())->toBe('https://shop.example.com/cart')
		->and(button('url', '$PRIMARY_SITE_URL')->getUrl())->toBe(getenv('PRIMARY_SITE_URL'));
});

test('resolves reference tags in links', function () {
	$admin = admin();

	expect(button('url', "{user:$admin->id:username}")->getUrl())->toBe(UrlHelper::siteUrl($admin->username));
});

test('refuses links that would run a script', function (string $value) {
	$button = button('url', $value);

	expect($button->validate())->toBeFalse()
		->and($button->getFirstError('value'))->toContain('scheme')
		->and($button->getUrl())->toBeNull()
		->and($button->isRenderable())->toBeFalse();
})->with([
	'javascript:alert(1)',
	'JavaScript:alert(1)',
	'data:text/html,<script>alert(1)</script>',
	'vbscript:msgbox(1)',
]);

test('holds what an alias resolves to to the same schemes', function () {
	Craft::setAlias('@sneaky', 'javascript:alert(1)');

	expect(button('url', '@sneaky')->getUrl())->toBeNull();
});

test('opens links in a new tab when asked to', function () {
	expect(button('url', 'https://example.com', ['newTab' => true])->getAction()->attributes(button('url', 'https://example.com', ['newTab' => true])))
		->toBe(['target' => '_blank', 'rel' => 'noopener noreferrer'])
		->and(button('url', 'https://example.com')->getAction()->attributes(button('url', 'https://example.com')))->toBe([]);
});

test('dials phone numbers without their spacing', function (string $value, string $url) {
	expect(button('phone', $value)->getUrl())->toBe($url);
})->with([
	['+43 1 234 56 78', 'tel:+4312345678'],
	['(01) 234-5678', 'tel:012345678'],
	['0043 1 2345678', 'tel:004312345678'],
]);

test('refuses phone numbers without digits to dial', function (string $type) {
	$button = button($type, 'call me');

	expect($button->validate())->toBeFalse()
		->and($button->getFirstError('value'))->toBe('call me is not a phone number.');
})->with(['phone', 'sms', 'whatsapp']);

test('asks for the value an action can’t do without', function (string $type, string $message) {
	$button = button($type);

	expect($button->validate())->toBeFalse()
		->and($button->getFirstError('value'))->toBe($message)
		->and($button->isRenderable())->toBeFalse();
})->with([
	['url', 'URL cannot be blank.'],
	['phone', 'Phone number cannot be blank.'],
	['email', 'Email address cannot be blank.'],
	['whatsapp', 'Phone number cannot be blank.'],
	['telegram', 'Username cannot be blank.'],
	['messenger', 'Page username cannot be blank.'],
]);

test('writes text messages with the message filled in', function () {
	expect(button('sms', '+43 660 1234567')->getUrl())->toBe('sms:+436601234567')
		->and(button('sms', '+43 660 1234567', ['message' => 'Call me back & soon'])->getUrl())
		->toBe('sms:+436601234567?&body=Call%20me%20back%20%26%20soon');
});

test('writes emails with the subject and the message filled in', function () {
	expect(button('email', 'hello@example.com')->getUrl())->toBe('mailto:hello@example.com')
		->and(button('email', 'hello@example.com', ['subject' => 'A question', 'body' => "Hi,\nI wondered"])->getUrl())
		->toBe('mailto:hello@example.com?subject=A%20question&body=Hi%2C%0AI%20wondered');
});

test('refuses email addresses that aren’t one', function () {
	$button = button('email', 'hello at example');

	expect($button->validate())->toBeFalse()
		->and($button->getFirstError('value'))->toBe('hello at example is not an email address.');
});

test('opens WhatsApp chats by the number in its international form', function (string $value, string $url) {
	expect(button('whatsapp', $value)->getUrl())->toBe($url);
})->with([
	['+43 660 1234567', 'https://wa.me/436601234567'],
	['0043 660 1234567', 'https://wa.me/436601234567'],
]);

test('opens WhatsApp chats with the message filled in, in a new tab', function () {
	$button = button('whatsapp', '+43 660 1234567', ['message' => 'Hello there']);

	expect($button->getUrl())->toBe('https://wa.me/436601234567?text=Hello%20there')
		->and($button->getAction()->attributes($button))->toBe(['target' => '_blank', 'rel' => 'noopener noreferrer']);
});

test('opens Telegram chats by username, however it was typed', function (string $value) {
	expect(button('telegram', $value)->getUrl())->toBe('https://t.me/contentreactor');
})->with(['contentreactor', '@contentreactor', 'https://t.me/contentreactor', 't.me/contentreactor/']);

test('opens Messenger chats by page username', function (string $value, string $url) {
	$button = button('messenger', $value);

	expect($button->validate())->toBeTrue()
		->and($button->getUrl())->toBe($url);
})->with([
	['content.reactor', 'https://m.me/content.reactor'],
	['https://m.me/content.reactor', 'https://m.me/content.reactor'],
]);

test('refuses usernames that couldn’t be one', function (string $type, string $value) {
	$button = button($type, $value);

	expect($button->validate())->toBeFalse()
		->and($button->getFirstError('value'))->toBe("$value is not a username.");
})->with([
	['telegram', 'no spaces please'],
	['telegram', 'content.reactor'],
	['messenger', 'a b'],
]);

test('leaves what happens on the page to the front end script', function (string $type, string $behavior) {
	$button = button($type);

	expect($button->validate())->toBeTrue()
		->and($button->getUrl())->toBeNull()
		->and($button->getAction()->attributes($button)['data-crfab-action'])->toBe($behavior)
		->and($button->isRenderable())->toBeTrue();
})->with([
	['backToTop', 'back-to-top'],
	['share', 'share'],
	['copy', 'copy'],
	['print', 'print'],
]);

test('tells the script what to copy and what to say once it has', function () {
	$page = button('copy');
	$code = button('copy', ' SUMMER24 ', ['feedback' => 'Code copied']);

	expect($page->getAction()->attributes($page))->toBe([
		'data-crfab-action' => 'copy',
		'data-crfab-value' => null,
		'data-crfab-feedback' => 'Copied',
	])->and($code->getAction()->attributes($code))->toBe([
		'data-crfab-action' => 'copy',
		'data-crfab-value' => 'SUMMER24',
		'data-crfab-feedback' => 'Code copied',
	]);
});

test('falls back to an option’s default until the button sets it', function () {
	expect(button('url', 'contact')->getOption('newTab'))->toBeFalse()
		->and(button('url', 'contact', ['newTab' => true])->getOption('newTab'))->toBeTrue()
		->and(button('url', 'contact')->getOption('nothing'))->toBeNull();
});

test('lets other plugins add actions and drop built-in ones', function () {
	$directions = new class extends Action {
		public function handle(): string
		{
			return 'directions';
		}

		public function name(): string
		{
			return 'Directions';
		}

		public function valueField(): ?array
		{
			return ['label' => 'Address'];
		}

		public function url(Button $button): ?string
		{
			return 'https://maps.example.com/?q=' . rawurlencode($button->value);
		}
	};

	Event::on(Actions::class, Actions::EVENT_REGISTER_ACTIONS, function (RegisterActionsEvent $event) use ($directions): void {
		$event->actions[] = $directions;
		unset($event->actions['print']);
	});

	$actions = plugin()->getActions();

	expect($actions->getAction('directions'))->toBe($directions)
		->and($actions->getAction('print'))->toBeNull()
		->and(button('directions', 'Stephansplatz 1, Wien')->getUrl())->toBe('https://maps.example.com/?q=Stephansplatz%201%2C%20Wien')
		->and(button('directions')->validate())->toBeFalse();
});

test('refuses actions that aren’t actions', function () {
	Event::on(Actions::class, Actions::EVENT_REGISTER_ACTIONS, function (RegisterActionsEvent $event): void {
		$event->actions[] = stdClass::class;
	});

	plugin()->getActions()->getAllActions();
})->throws(InvalidConfigException::class);

test('keeps buttons of actions that are gone, without showing them', function () {
	$button = button('directions', 'Stephansplatz 1');

	expect($button->getAction())->toBeNull()
		->and($button->isRenderable())->toBeFalse()
		->and($button->getUrl())->toBeNull()
		->and($button->getIconHandle())->toBe('link')
		->and($button->validate())->toBeFalse()
		->and($button->getFirstError('type'))->toBe('directions is not an action.');
});

test('implements the interface other plugins write actions against', function () {
	foreach (plugin()->getActions()->getAllActions() as $action) {
		expect($action)->toBeInstanceOf(ActionInterface::class);
	}
});

# FAB Menu

<img src="src/icon.svg" alt="" width="64" height="64" align="right">

**One tap to call, chat or share.**

Floating action buttons (FABs) for the front end of a Craft CMS site: a phone number to tap, a
WhatsApp chat, a link to the contact page, a way back to the top. Editors put them together in the
control panel, with a live preview, and decide where, when and to whom they are shown.

Buttons come in **groups**. A group sits in one corner or along one edge of the page, either as a
menu behind one main button or as a stack with every button in view. A group has as many buttons as
it needs, and a site as many groups as its [edition](#editions) has.

## Requirements

- Craft CMS 5.8 or later
- PHP 8.2 or later

## Installation

From the **Plugin Store** in your control panel, or with Composer:

```bash
composer require contentreactor/fab-menu
php craft plugin/install fab-menu
```

With DDEV:

```bash
ddev composer require contentreactor/fab-menu
ddev craft plugin/install fab-menu
```

## Editions

| | Lite | Pro |
| --- | :---: | :---: |
| Groups | One | As many as you need |
| Buttons in a group | As many as you need | As many as you need |
| Every action, layout and position, the looks, the icons and your own icons | ✓ | ✓ |
| A place of its own on mobile | ✓ | ✓ |
| Attention animations: a pulse, a bounce and a wiggle, and the effects your own code registers | ✓ | ✓ |
| Rules for devices, visitors, pages, the delay and the scroll distance | ✓ | ✓ |
| Sites: groups for the site groups, languages and sites you pick, with texts and values for each | ✓ | ✓ |
| Templating, the JavaScript API and the events that extend the plugin | ✓ | ✓ |
| Dates: showing a group from one date to another | | ✓ |
| Opening hours | | ✓ |
| Pushing clicks to the data layer | | ✓ |
| Attention Animation Designer: five more effects, and the speed, strength, rhythm, start and end of any animation | | ✓ |

The plugin installs as Lite, which is free.

Lite works with the first group in the list. A site that goes from Pro to Lite keeps the others: they
can still be edited, put in another order or deleted, but they are left off the site, and are back
on it with Pro. The list grays them out and says on each of them why it is off the site, and so does
the group's own screen. To have Lite show a different one, drag it to the top of the list.

The same goes for the rest of what comes with Pro. A group keeps its dates and opening hours, and
the setting for click tracking stays stored, but Lite doesn't go by them: a group with dates or
opening hours is shown at any time, and nothing is pushed to the data layer. A group keeps the
design of its animation as well. Lite plays effects as they come, and none of the five that come
with Pro.

## Usage

The plugin adds a **FAB Menu** section to the control panel. Create a group there, add
buttons to it, and save: the group shows up on the site, right before `</body>`, without touching a
template.

A group's screen has three tabs, a fourth on multi-site installs, and a preview in the sidebar, behind
the **Preview** bar under the group's status. It drops down over the screen without moving anything, and follows along as you
edit until you put it away again. The browser remembers whether you left it showing.

### Buttons

Each button has a label, an icon and something it does. Drag the buttons, or move them with the
arrow keys on their handle, to put them in order, and switch one off to keep it for later.

| Action | What it takes | What it does |
| --- | --- | --- |
| Link | A URL, a path like `contact`, an anchor, or a reference tag like `{entry:123:url}` | Opens the link, in a new tab if you say so |
| Phone call | A phone number | Starts a call (`tel:`) |
| Email | An address, and optionally a subject and a message | Opens a new email (`mailto:`) |
| Text message (SMS) | A phone number, and optionally a message | Opens a new text message |
| WhatsApp | A phone number, and optionally a message | Opens the chat on wa.me |
| Telegram | A username | Opens the chat on t.me |
| Messenger | A page username | Opens the chat on m.me |
| Back to top | Nothing | Scrolls to the top of the page |
| Share this page | Nothing | Opens the device's share sheet, or copies the page's link where there is none |
| Copy to clipboard | A text, or nothing for the page's link | Copies it, and says so |
| Print this page | Nothing | Opens the print dialog |

Link values may also hold environment variables and aliases. A link that can't be resolved any
more, say a reference tag to an entry that was deleted since, leaves its button out on the site
rather than showing it broken.

A button wears its action's icon unless you pick another, from the 36 that ship with the plugin or
from [your own](#icons), and its group's colors and outline color unless you give it its own. It
shows its label the way the group shows them, or its own way: on hover, always or never. One without
a label says
what pressing it does, in the site's language: “Call”, “Send an email”, “Chat on WhatsApp”, “Open
the link” and so on, or the name of an action that says it already, like “Back to top”. The label
field shows it while it is blank.

### Appearance

- **Position**: one of the four corners, or the middle of one of the four edges. Top and bottom are
  centered between the sides, left and right sit halfway down. Each comes with a distance to the
  edges it is next to.
- **Position on mobile**: the same as on desktop, until *Same position on mobile* is turned off. The
  group then has a position, a direction and distances of its own for screens narrower than the
  [breakpoint](#settings), and the preview shows either screen.
- **Layout**: a menu that opens from one main button, on click or on hover, or a stack that shows
  every button; either one vertical or horizontal
- **Group label**: what screen readers call the group, and what the main button of a menu says. Blank
  for “Quick actions”, in the site's language. The [skip link](#keyboard-access) goes by the group's
  name instead.
- **Buttons**: small, medium or large; circles, rounded squares or squares with sharp corners; in a
  color, with their icons in another
- **Labels**: shown on hover, always, or never (screen readers always get them), in a color, with
  their text in another. Each button can show its own label its own way.
- **Shadow**: none, small, medium or large, in a color of your choice. Browsers from before 2023, which
  can't mix colors, show it in black.
- **Outline**: a line around each button, the main button included, from 1 to 10 pixels wide, in a
  color of your choice. Buttons can have a color of their own.
- **Attention**: an animation that has the main button of a menu, or the buttons of a stack, move
  every now and then: a pulse, a bounce or a wiggle, for a second out of every three. Nothing moves
  for visitors who asked their device for less motion, while a menu is open, or under the pointer.
  A project can [register effects of its own](#animations).

#### Attention Animation Designer (Pro)

Pro adds five effects (shake, swing, tada, heartbeat and rubber band) and a design for each
animation, the ones a project registered included, which the preview plays as it is changed:

- **Buttons that move**, for a stack: every button at once, one after another, or only the first
- **Length of a run**, from 0.2 to 5 seconds, and its **strength**, from a quarter of what the effect
  does by itself to twice that
- **Pause between runs**, up to a minute, and the **number of runs**, or no end to them
- **Start**: when the group appears, or when the visitor is idle, which is when they have not moved
  the pointer, typed, touched or scrolled. The **wait before the first run** is how long the group has
  been on the screen, or how long the visitor has done nothing (a second at least). An animation that
  waits for an idle visitor comes to rest as soon as they do something, and starts over the next time
  they are idle.
- **Stop once the group has been used**: the animation ends when the visitor opens the menu or
  presses a button, and stays off until the next page

The script directs a designed animation. Where it has not run, the effect plays the way it does on
Lite.

### Visibility

- **Devices**: everywhere, on desktop only or on mobile only
- **Visitors**: everyone, guests only or logged-in users only. Where Craft has user groups, which
  is on its Pro edition, logged-in users can be narrowed down to the members of the groups you tick.
  Admins are no exception: a group for members is shown to members.
- **Pages**: every page, only the listed ones, or every page but the listed ones. One path per
  line, where `*` stands for anything, so `blog/*` covers everything under the blog, and `/` is the
  homepage.
- **Dates** (Pro): from a start date, until an end date, or both
- **Opening hours** (Pro): only on certain days of the week and between certain times, in the site's
  time zone wherever the visitor is. Hours may run past midnight.
- **Timing**: after a number of seconds on the page, after the visitor has scrolled a part of the
  way down, or both. A group that waits for a scroll distance goes away again when the visitor
  scrolls back above it, as a button back to the top should. Turn **Hide again when scrolling back
  up** off for a group that stays once it has appeared.

Devices, opening hours and timing are checked in the browser, so they keep working on pages served
from a static cache. Visitors, pages, dates and the site are checked when the page is rendered, and
are cached along with it.

### Sites

On a multi-site install a group is on every site, or on the ones it picks on its **Sites** tab: the
sites of the site groups ticked, the sites in the languages ticked, and the sites ticked one by one,
all of them added up. A site that joins one of those site groups or takes one of those languages
gets the group, and a site that leaves loses it. A group whose sites are all deleted goes with them.
One whose picks no site matches any more, say because its sites took another language, stays on the
sites it was on, shown on none of them, until its picks are fixed. The list of groups says what each
one picks.

The group's screen has Craft's site menu, to edit the group on each of its sites, and the switch for
its status on the site it is edited on, next to the one for all of them. Pages show a group where
both are on.

What a group says can differ from site to site: its name, its group label, and its buttons' labels
and texts, like an email's subject or a WhatsApp message. So can its buttons' values: the phone
number, the address, the link. The Sites tab sets how each is shared, the way Craft's own fields
do:

- **Texts**: the same on every site, for each site group, for each language or for each site (the
  default)
- **Values**: the same on every site, for each site group, for each language or for each site (the
  default)

A group saved on one site brings what it says there to the sites that share it, and leaves the
others as they are. A new group shares nothing until it's told to: what it says on one site is saved
there and nowhere else. A site a group is put on starts out with what the group says on a site it
shares that with, like another one in its language, or else on the site it was saved on. The rest of
the group is the same everywhere: its buttons and their order, icons and colors, its looks and its
rules. A button added on one site starts out on the others with what it says there, and a button
that does something else now starts over on every site.

The fields that differ by site wear Craft's language indicator. A site that is the only one has
neither the tab nor the indicators.

### Permissions

Users who aren't admins need the **Access FAB Menu** permission to see the section, and can do
everything in it once they have it, on the sites they have permission to edit. The plugin's settings
are for admins, as always.

On a multi-site install, a user who may edit only some of the sites:

- edits groups on those sites, and starts new ones on them
- deletes a group only if they may edit every site it's on
- ticks and unticks a site group, a language or a site only if they may edit all the sites it stands
  for
- changes how a group's texts and values are shared only if they may edit every site it's on

What all sites share is still theirs to change on a group they can edit: its buttons, its looks, its
rules and its **Enabled** switch. So is the order of the groups, which is one for all sites.

### Keyboard access

The groups are added at the end of the page, so the Tab key reaches them after everything else. The
plugin makes up for that on every site it is on, without changes to the site's templates:

- **A skip link for each group**, which shows only while it has the focus and takes the focus
  straight to the group: to the main button of a menu, or to the first button of a stack. It says
  “Skip to:” and the group's title, the name it has in the control panel on that
  [site](#sites), in the site's language. The title also goes through the site's own translations, in
  `translations/{language}/site.php`. The link finds its place on the page by itself: right after the
  site's own skip links where the page starts with some (in-page links like `#main`, the first things
  the Tab key reaches, side by side or in one list), and at the very start of the page otherwise.
  The link is there while its group is: not on the devices the group isn't for, and not while it
  waits for a delay, a scroll distance or its opening hours.
- **Room at the bottom of the screen** for the groups there, so that what the Tab key moves to doesn't
  end up behind their buttons. The page's `scroll-padding-bottom` is as much as the group that needs
  the most, and an element that is behind a group all the same, say one only partly out of sight, is
  scrolled out from behind it. Where the page ends too soon for that, as it can for the last links
  in a footer, it gets the room it lacks at its end: an empty `div.crfab-spacer` after everything
  else. Only once the focus needs it, so the page looks as it always does to everyone else.
- **Menus** open with Enter or Space, close with Escape, which hands the focus back to the main
  button, and close as the focus leaves them, the Tab key past the last button included. Labels show
  on keyboard focus as they do on hover. A menu's name is on its main button, and a stack's on the
  group, so screen readers read each once.

## Settings

**Settings** → **Plugins** → **FAB Menu**, or in `config/fab-menu.php`, which wins
over what the screen says:

```php
<?php

return [
	// Add the groups to every page, right before </body>. Off for templates that print them themselves.
	'autoInject' => true,
	// Load the plugin's stylesheet. Off for sites that style the buttons themselves.
	'includeCss' => true,
	// The viewport width, in pixels, from which a screen counts as desktop
	'mobileBreakpoint' => 768,
	// A link at the start of the page that takes keyboard users straight to each group
	'skipLink' => true,
	// Room at the bottom of the screen for the groups there, so focused elements don't end up behind them
	'keepFocusVisible' => true,
	// Push clicks on buttons to window.dataLayer, for Google Tag Manager and the like (Pro)
	'trackClicks' => false,
	// The name of the event that is pushed
	'dataLayerEvent' => 'fab_click',
	// A folder of SVG files to add to the icons, e.g. '@root/icons'
	'iconsPath' => '',
];
```

[Icons](#icons) has more on the last one.

With click tracking on, which takes the Pro edition, every click on a button pushes this:

```js
{
	event: 'fab_click',
	fab_group: '<the group’s UID>',
	fab_type: 'phone',
	fab_label: 'Call us',
	fab_url: 'tel:+4312345678',
}
```

## Templating

Nothing is needed in a template by default. To decide where the markup goes yourself, print it:

```twig
{{ craft.fabMenu.render() }}
```

A page that prints the groups this way doesn't get them a second time before `</body>`.

```twig
{# One group, whatever its rules say, by its UID or ID, with what it says on the current site #}
{{ craft.fabMenu.renderGroup('2f6c1e0a-7b1d-4c0e-9a55-0c3f5d1e8a42') }}

{# The groups as elements: all of them, or the ones shown on this page #}
{% for group in craft.fabMenu.groups %}…{% endfor %}
{% for group in craft.fabMenu.visibleGroups %}…{% endfor %}

{# Whether the plugin runs on its Pro edition #}
{% if craft.fabMenu.isPro %}…{% endif %}
```

`renderGroup()` prints nothing for a group that isn't on the current site. On Lite, `render()` and
`renderGroup()` print the first group in the list and nothing for the others.

### Your own markup

Copy [`src/templates/_frontend/group.twig`](src/templates/_frontend/group.twig) to
`templates/_fab-menu/group.twig` in your project and change it there. The comment at its
top lists the variables it gets. The plugin's stylesheet and script go by the `crfab` classes and the
`data-crfab` attributes, so keep those if you keep either.

### Your own styles

A group's look is a handful of custom properties on its element, which a stylesheet can override:

```css
.crfab {
	--crfab-size: 64px;
	--crfab-radius: 16px;
	--crfab-label-radius: 8px;
	--crfab-gap: 16px;
	--crfab-bg: #0f766e;
	--crfab-fg: #fff;
	--crfab-label-bg: #111827;
	--crfab-label-fg: #fff;
	--crfab-shadow-color: #000;
	--crfab-outline-width: 2px;
	--crfab-outline-color: #fff;
}
```

`--crfab-x`, `--crfab-y` and `--crfab-z` hold the distances to the edges and the `z-index`. A group in
the middle of an edge has no use for one of the two distances: `--crfab-x` at the top and bottom,
`--crfab-y` on the left and right. Apart from the gap, a group sets these properties inline from what
was picked on its screen, so an override needs `!important`. For styles that are yours from the
ground up, turn the `includeCss` setting off.

A group with a shadow has the classes `crfab--shadow` and one for its size, like
`crfab--shadow-medium`. Each button, the main one included, says when its label shows in a class of
its own: `crfab-button--label-hover`, `crfab-button--label-always` or `crfab-button--label-never`. The
group says how it shows its labels as well, in `crfab--labels-hover` and the like, but it's the
buttons' classes the stylesheet goes by.

A group says where it sits in classes: `crfab--bottom-right` and `crfab--vertical`, for example. One
with a place of its own on mobile says it twice, as `crfab--d-bottom-right crfab--d-vertical` for
desktop and `crfab--m-bottom crfab--m-horizontal` for mobile, and has its distances on mobile in
`--crfab-mx` and `--crfab-my`. The rules that tell the two apart at the breakpoint from the settings
are added to the pages that have such a group, in a `<style>` element. They are left out along with
the stylesheet when `includeCss` is off.

An animation is a class for its effect, `crfab--tada` for example. A designed one has the length of a
run and its strength in `--crfab-anim-duration` and `--crfab-anim-strength`. Once the script directs
it, the group has the class `crfab--directed`, and the buttons that move have `is-moving` for as long
as a run takes. An [effect that was registered](#animations) has no class. Its group names the
keyframes in `--crfab-anim-name`.

A [skip link](#keyboard-access) is an `a.crfab-skip`, in an `li.crfab-skip-item` where it goes in a
list. It has its group's `--crfab-label-bg`, `--crfab-label-fg` and `--crfab-label-radius`, which the
stylesheet colors it with. Where it sits, and that it only shows while it has the focus, is in a
`<style>` element of its own that stays when `includeCss` is off, so a site that styles the link
itself only needs to give it a look.

The room at the bottom of the screen is in `--crfab-clearance` on the `<html>` element, which has the
class `crfab-clear` while there is any, and the page's `scroll-padding-bottom` is that much. A site
with something else at the bottom of the screen, like a cookie bar, can set its own amount in
`--crfab-scroll-padding`:

```css
html {
	--crfab-scroll-padding: calc(var(--crfab-clearance, 0px) + 64px);
}
```

## JavaScript

The front end script is about 3 kB gzipped, has no dependencies, and is only loaded on pages that
show a group. The buttons that are links work without it, and a menu opens on focus.

```js
// A group's menu, by the group's element or its ID
FabMenu.open('crfab-2f6c1e0a-7b1d-4c0e-9a55-0c3f5d1e8a42')
FabMenu.close(element)
FabMenu.toggle(element)

// Groups that were added to the page later, e.g. by an Ajax navigation
FabMenu.init(container)
```

Groups and buttons say what happens to them, with events that bubble:

| Event | On | When |
| --- | --- | --- |
| `crfab:show`, `crfab:hide` | The group | It appears or disappears, e.g. as the visitor scrolls past its scroll distance or its opening hours start |
| `crfab:open`, `crfab:close` | The group | Its menu opens or closes |
| `crfab:click` | The button | It was pressed. `event.detail` has the `group`, `type`, `label` and `url`. |

```js
document.addEventListener('crfab:click', event => {
	plausible('FAB click', { props: { type: event.detail.type } })
})
```

## Extending

### Actions

An action is a class that says what a button links to. Extending `Action` leaves the handle, the
name, the field for the value and the URL to write:

```php
use ContentReactor\FabMenu\Actions\Action;
use ContentReactor\FabMenu\Models\Button;

class Directions extends Action
{
	public function handle(): string
	{
		return 'directions';
	}

	public function name(): string
	{
		return 'Directions';
	}

	public function icon(): string
	{
		return 'map-pin';
	}

	public function valueField(): ?array
	{
		return ['label' => 'Address'];
	}

	public function url(Button $button): ?string
	{
		return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($button->value);
	}
}
```

Register it from a module or a plugin:

```php
use ContentReactor\FabMenu\Events\RegisterActionsEvent;
use ContentReactor\FabMenu\Services\Actions;
use yii\base\Event;

Event::on(Actions::class, Actions::EVENT_REGISTER_ACTIONS, function(RegisterActionsEvent $event): void {
	$event->actions[] = Directions::class;
	// The built-in ones are keyed by their handle, so they can be dropped or replaced
	unset($event->actions['print']);
});
```

Actions can also have options of their own (`optionFields()`), validate what was entered
(`validate()`) and add attributes to the button (`attributes()`). Options of the `text` and
`textarea` types are texts, which differ by [site](#sites) the way the group says its texts do, and
the others are the same everywhere; `'translatable' => true` or `false` on a field says otherwise.
[`ActionInterface`](src/Actions/ActionInterface.php) has the details. One that extends `Action` can
also say what a button without a label says on the site (`defaultLabel()`), where its name doesn't
say what pressing the button does: “Get directions” rather than “Directions”. Without it, and for an
action that only implements the interface, that is the action's name.

For a button that does something on the page instead of linking somewhere, extend `ScriptAction`,
name a behavior, and register that behavior in the browser:

```php
use ContentReactor\FabMenu\Actions\ScriptAction;

class OpenChat extends ScriptAction
{
	public function handle(): string
	{
		return 'openChat';
	}

	public function name(): string
	{
		return 'Open the chat';
	}

	protected function behavior(): string
	{
		return 'open-chat';
	}
}
```

```js
FabMenu.registerAction('open-chat', ({ button, group, event }) => {
	window.myChat.open()
})
```

### Icons

Icons are SVGs drawn with `currentColor`, which is what lets a button color them. There are two
ways to add your own to the ones the plugin ships with.

**A folder of SVG files**, named under **Icon folder** in the settings or as `iconsPath` in the
config file. It takes an alias or an environment variable, like `@root/icons`. Every file in the
folder is an icon, with the name of the file as its handle: `Gift Card.svg` is `gift-card`. The
files are printed as they are, so the folder is a place for icons you trust.

**An event**, from a module or a plugin, with markup or the path of a file:

```php
use ContentReactor\FabMenu\Events\RegisterIconsEvent;
use ContentReactor\FabMenu\Services\Icons;
use yii\base\Event;

Event::on(Icons::class, Icons::EVENT_REGISTER_ICONS, function(RegisterIconsEvent $event): void {
	$event->icons['ticket'] = '@root/icons/ticket.svg';
});
```

The icons from the folder come first where icons are picked, in alphabetical order. An icon with
the handle of one the plugin ships with takes its place, which is how a site redraws `phone` or
`mail` for all of its buttons. The event has the last word.

### Animations

An effect is a set of `@keyframes` for one run, from rest and back to it. A module or a plugin
registers it, on either edition:

```php
use ContentReactor\FabMenu\Events\RegisterAnimationsEvent;
use ContentReactor\FabMenu\Services\Animations;
use yii\base\Event;

Event::on(Animations::class, Animations::EVENT_REGISTER_ANIMATIONS, function(RegisterAnimationsEvent $event): void {
	$event->animations['flip'] = [
		'label' => Craft::t('site', 'Flip'),
		'css' => '@root/src/css/fab-flip.css',
	];
});
```

```css
@keyframes crfab-flip {
	from {
		transform: rotateY(0);
	}

	to {
		transform: rotateY(calc(360deg * var(--crfab-anim-strength, 1)));
	}
}
```

The key is the effect's handle: lowercase letters, numbers and hyphens. The handles of the plugin's
own effects are taken, and `none` is too. What can't be an effect is left out, with a warning in the
log.

| | |
| --- | --- |
| `label` | What the effect is called where it is picked. Without one, it is named after its handle. A string in place of the list is the label. |
| `keyframes` | The name of the keyframes. `crfab-` and the handle unless you say otherwise. |
| `css` | The CSS the keyframes are in, or the path of a file with it, which takes an alias. It is added to the pages that have a group with the effect, in a `<style>` element, and to the preview on the group's screen. Leave it out for keyframes your stylesheet has: the preview then stands still. It is left out along with the stylesheet when `includeCss` is off. |

The effect then joins the plugin's own on the group's screen. Lite plays it for a second out of every
three. On Pro it has the designer, which decides how long a run takes, the pause, the number of runs
and what starts and stops them. For the strength to count as well, multiply what the effect does by
`--crfab-anim-strength`, as above. It is 1 unless the designer says otherwise.

Two things are different from the plugin's own effects. The script asks for every run, on Lite too,
so nothing moves on a page where it has not run. And a button's label is part of the button, so it
moves along: an effect that turns a button over turns its label over with it.

### Other events

| Event | Raised |
| --- | --- |
| `Groups::EVENT_BEFORE_SAVE_GROUP`, `EVENT_AFTER_SAVE_GROUP` | Around saving a group. Setting `isValid` to `false` before stops it. |
| `Groups::EVENT_BEFORE_DELETE_GROUP`, `EVENT_AFTER_DELETE_GROUP` | Around deleting a group, likewise |
| `Visibility::EVENT_DEFINE_VISIBILITY` | Once a group's rules have decided whether it is shown for a request, with the verdict open to changes |
| `Frontend::EVENT_AFTER_RENDER_GROUP` | Once a group has been rendered, with its markup open to changes |

```php
use ContentReactor\FabMenu\Events\GroupVisibilityEvent;
use ContentReactor\FabMenu\Services\Visibility;
use yii\base\Event;

// No buttons on top of the checkout
Event::on(Visibility::class, Visibility::EVENT_DEFINE_VISIBILITY, function(GroupVisibilityEvent $event): void {
	if (str_starts_with($event->context->uri, 'checkout')) {
		$event->visible = false;
	}
});
```

## Localization

The control panel and the texts the plugin puts on the site are in English, German (`de`) and
Serbian in the Latin script (`sr-Latn`). Labels are whatever editors type, and each site can have its
own: see [Sites](#sites).

German is read by every German site, whatever its region: `de-AT` and `de-CH` go by `de`. Serbian
is read by sites whose language is `sr-Latn` itself. Craft falls back from a language with a region
to its first two letters, so `sr-Latn-RS` looks for `sr`, which the plugin leaves to Cyrillic and
has no wording for. A project with such a site can copy
`src/translations/sr-Latn/fab-menu.php` to its own `translations/sr-Latn-RS/fab-menu.php`.

Craft has no Serbian of its own, so a control panel user can only pick it once the project lists it
in the `extraAppLocales` config setting. The plugin's screens are in Serbian then, and Craft's own
wording around them stays in English.

To change a wording, or to add a language, put a `fab-menu.php` in the project's `translations`
folder for that language, with the English as the keys.

## Development

The repository comes with a DDEV project that serves a sandbox Craft site out of `tests/_craft`,
with the plugin installed from the working copy:

```bash
ddev start
ddev composer install
ddev npm install
ddev setup          # installs Craft and the plugin, on Pro, and adds three groups to look at
```

The sandbox is at <https://plugin-fab-menu.ddev.site>, its control panel under `/admin`
(`admin` / `password`).

| Command | What it does |
| --- | --- |
| `ddev pest` | Runs the PHP tests, which boot Craft from the sandbox and share its database. Everything a test writes is rolled back. They run on Pro, and switch to Lite with `useEdition()` where Lite is what they are about. |
| `ddev npm test` | Runs the JavaScript tests |
| `ddev check-cs`, `ddev fix-cs` | Checks or applies the code style |
| `ddev phpstan` | Runs the static analysis |
| `ddev npm run prettier` | Formats the JavaScript and SCSS sources |
| `ddev npm run watch` | Rebuilds `public/*/dist` from `assets/*/src` as files change |
| `ddev npm run prod` | Builds the minified files that are committed |
| `ddev craft …` | Runs a Craft console command in the sandbox |

The built files in `public/*/dist` are committed, and CI fails when they don't match their sources.

## Credits

Most of the icons are from [Feather](https://feathericons.com), used under the MIT license. See
[`src/icons/LICENSE.md`](src/icons/LICENSE.md).

## License

FAB Menu is released under the [Craft License](https://craftcms.github.io/license/). See
[LICENSE.md](LICENSE.md).

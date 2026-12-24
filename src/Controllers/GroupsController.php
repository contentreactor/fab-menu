<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Controllers;

use ContentReactor\FabMenu\Elements\Group;
use ContentReactor\FabMenu\Enums\AnimationStart;
use ContentReactor\FabMenu\Models\{
	Appearance,
	Button,
	Rules,
	SiteTargeting,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Web\Assets\Cp\CpAsset;
use Craft;
use craft\base\Field;
use craft\elements\User;
use craft\enums\CmsEdition;
use craft\helpers\{
	Cp,
	ElementHelper,
	Html,
	Json,
	UrlHelper,
};
use craft\models\{
	Site,
	SiteGroup,
	UserGroup,
};
use craft\web\{
	Controller,
	View,
};
use yii\web\{
	BadRequestHttpException,
	ForbiddenHttpException,
	NotFoundHttpException,
	Response,
};

/**
 * The control panel section: the list of groups, and the screen a group and its buttons are edited on.
 */
class GroupsController extends Controller
{
	public function beforeAction($action): bool
	{
		if (!parent::beforeAction($action)) {
			return false;
		}

		$this->requirePermission(Plugin::PERMISSION_ACCESS);

		return true;
	}

	public function actionIndex(): Response
	{
		$isMultiSite = Craft::$app->getIsMultiSite();
		$groups = Plugin::getInstance()->getGroups();
		// Each group with its name on the site the control panel is on, where it's on that one
		$all = $groups->getAllGroups($this->requestedSite()->id);

		// Lite on a site with more groups than it shows. Which ones it leaves off goes by their place in the list,
		// and a drag changes that without a word to this screen. So every row says what it is in either place,
		// and the stylesheet goes by where the row is: see `.crfab-groups--held`.
		$held = count($groups->getAvailableGroups()) < count($all);
		$heldReason = Craft::t(Plugin::HANDLE, 'Off the site: FAB Menu Lite shows only the first group in the list.');

		$user = self::requireUser();

		// The table prints its cells as markup, so what goes into them is encoded here
		$tableData = array_map(static fn(Group $group): array => [
			'id' => $group->id,
			'title' => (string)$group->title,
			'url' => $group->getCpEditUrl(),
			'status' => $group->isLive(),
			'place' => $held
				? Html::tag('span', Html::encode($group->enabled ? Craft::t('app', 'Live') : Craft::t('app', 'Disabled')), ['class' => 'crfab-held__first'])
					. Html::tag('span', Html::encode($heldReason), ['class' => 'crfab-held__rest'])
				: null,
			'buttons' => count($group->getButtons()),
			'position' => Html::encode($group->getAppearance()->getPosition()->label()),
			'sites' => Html::encode($group->getSiteTargeting()->describe()),
			// Whether the table has a delete button for the group
			'_showDelete' => $group->canDelete($user),
		], $all);

		$this->view->registerAssetBundle(CpAsset::class);

		return $this->renderTemplate(Plugin::HANDLE . '/groups/_index.twig', [
			'tableData' => $tableData,
			'isMultiSite' => $isMultiSite,
			'held' => $held,
			'canCreate' => $groups->canCreateGroup(),
			// Lite says where it stops once it has: at its one group, and at the ones a site has left from Pro
			'notice' => match (true) {
				$groups->canCreateGroup() => null,
				$held => Craft::t(Plugin::HANDLE, 'FAB Menu Lite shows the first group in the list. The others are kept as they are, and are back on the site with FAB Menu Pro. To show a different one, drag it to the top.'),
				default => Plugin::liteMessage(),
			},
		]);
	}

	/**
	 * @param Group|null $group The group as it was posted, when saving it failed
	 */
	public function actionEdit(?int $groupId = null, ?Group $group = null): Response
	{
		$plugin = Plugin::getInstance();
		$site = $this->requestedSite();

		if ($group === null) {
			if ($groupId !== null) {
				$group = $plugin->getGroups()->getGroupById($groupId, $site->id);

				if ($group === null) {
					throw new NotFoundHttpException('Group not found');
				}

				// A group that isn't on the site asked for is edited on one it's on: that it's stored on, as a group whose
				// picks no site matches any more is still on the sites it was on
				if ($group->siteId !== $site->id) {
					$siteIds = array_values(array_intersect(Craft::$app->getSites()->getEditableSiteIds(), $group->getSavedSiteIds()));

					if ($siteIds === []) {
						throw new ForbiddenHttpException('User not authorized to edit this group on any of its sites.');
					}

					return $this->redirect(UrlHelper::cpUrl(Plugin::HANDLE . '/groups/' . $group->id, [
						'site' => Craft::$app->getSites()->getSiteById($siteIds[0], true)?->handle,
					]));
				}
			} else {
				if (!$plugin->getGroups()->canCreateGroup()) {
					throw new ForbiddenHttpException(Plugin::liteMessage());
				}

				$group = self::newGroup($site);
			}
		}

		$isNew = $group->id === null;
		$isMultiSite = Craft::$app->getIsMultiSite();
		$title = $isNew ? Craft::t(Plugin::HANDLE, 'Create a new group') : (string)$group->title;
		$site = $group->getSite();

		$this->view->registerAssetBundle(CpAsset::class);

		$variables = [
			'group' => $group,
			'appearance' => $group->getAppearance(),
			'rules' => $group->getRules(),
			'siteTargeting' => $group->getSiteTargeting(),
			'isNew' => $isNew,
			'isMultiSite' => $isMultiSite,
			'site' => $site,
			'canShare' => self::canEditAllSites($group),
			// What the fields that differ by site say about it
			'translation' => self::translation($group->textTranslationMethod, $group->valueTranslationMethod),
			'isPro' => $plugin->isPro(),
			// The effects of an animation the edition has, and the ones it shows out of reach
			'animationOptions' => $plugin->getAnimations()->getOptions(),
			'available' => $plugin->getGroups()->isAvailable($group),
			// Craft only tells users apart by group from its Pro edition up
			'userGroupOptions' => array_map(
				static fn(UserGroup $userGroup): array => ['label' => $userGroup->name, 'value' => $userGroup->uid],
				Craft::$app->edition->value >= CmsEdition::Pro->value ? Craft::$app->getUserGroups()->getAllGroups() : [],
			),
			...($isMultiSite ? self::siteOptions() : []),
		];

		// Where the screen goes back to, on this site
		$siteParams = $isMultiSite ? ['site' => $site->handle] : [];

		$response = $this->asCpScreen()
			->title($title)
			->selectedSubnavItem('groups')
			->addCrumb(Craft::t(Plugin::HANDLE, 'FAB Menu'), UrlHelper::cpUrl(Plugin::HANDLE))
			->action(Plugin::HANDLE . '/groups/save')
			->redirectUrl(UrlHelper::cpUrl(Plugin::HANDLE, $siteParams))
			// What Ctrl/Command + S does: a screen only gets that shortcut from an action that asks for it
			->addAltAction(Craft::t('app', 'Save and continue editing'), [
				'redirect' => Plugin::HANDLE . '/groups/{id}' . ($siteParams !== [] ? '?' . http_build_query($siteParams) : ''),
				'shortcut' => true,
				'retainScroll' => true,
			])
			->editUrl($group->getCpEditUrl())
			->tabs([
				'buttons' => [
					'label' => Craft::t(Plugin::HANDLE, 'Buttons'),
					'url' => '#buttons',
					'class' => $group->hasErrors('buttons') ? 'error' : null,
				],
				'appearance' => [
					'label' => Craft::t(Plugin::HANDLE, 'Appearance'),
					'url' => '#appearance',
					'class' => $group->hasErrors('appearance') ? 'error' : null,
				],
				'visibility' => [
					'label' => Craft::t(Plugin::HANDLE, 'Visibility'),
					'url' => '#visibility',
					'class' => $group->hasErrors('rules') ? 'error' : null,
				],
				// Which sites the group is on, and how what it says differs between them
				...($isMultiSite ? ['sites' => [
					'label' => Craft::t(Plugin::HANDLE, 'Sites'),
					'url' => '#sites',
					'class' => $group->hasErrors('siteTargeting') || $group->hasErrors('textTranslationMethod') || $group->hasErrors('valueTranslationMethod') ? 'error' : null,
				]] : []),
			])
			->contentTemplate(Plugin::HANDLE . '/groups/_edit.twig', $variables)
			->metaSidebarTemplate(Plugin::HANDLE . '/groups/_sidebar.twig', $variables);

		// The sites the group can be edited on, each with its status there. A new one can be started on any.
		if ($isMultiSite) {
			$statuses = $isNew ? [] : ElementHelper::siteStatusesForElement($group, true);
			$selectable = [];

			foreach (Craft::$app->getSites()->getEditableSites() as $editable) {
				if ($isNew) {
					$selectable[] = $editable;
				} elseif (isset($statuses[$editable->id])) {
					$selectable[] = ['site' => $editable, 'status' => $statuses[$editable->id] ? Group::STATUS_ENABLED : Group::STATUS_DISABLED];
				}
			}

			$response->site($site)->selectableSites($selectable);
		}

		if (!$isNew) {
			$response->addAltAction(Craft::t('app', 'Delete'), [
				'action' => Plugin::HANDLE . '/groups/delete',
				'redirect' => Plugin::HANDLE,
				'destructive' => true,
				'confirm' => Craft::t(Plugin::HANDLE, 'Are you sure you want to delete “{name}” and its buttons?', [
					'name' => (string)$group->title,
				]),
			]);
		}

		return $response;
	}

	public function actionSave(): ?Response
	{
		$this->requirePostRequest();

		$group = $this->groupFromPost();

		if (!Plugin::getInstance()->getGroups()->saveGroup($group)) {
			return $this->asModelFailure(
				$group,
				// The edition's limit is the whole story where it's the reason, and no field has it to show
				$group->getFirstError('edition') ?? Craft::t(Plugin::HANDLE, 'Couldn’t save the group.'),
				'group',
				['errors' => $this->collectErrors($group)],
			);
		}

		return $this->asModelSuccess(
			$group,
			Craft::t(Plugin::HANDLE, 'Group saved.'),
			'group',
		);
	}

	public function actionDelete(): Response
	{
		$this->requirePostRequest();

		$id = (int)($this->request->getBodyParam('id') ?? $this->request->getRequiredBodyParam('groupId'));
		$groups = Plugin::getInstance()->getGroups();

		if ($groups->getGroupById($id)?->canDelete(self::requireUser()) === false) {
			throw new ForbiddenHttpException('User not authorized to edit this group on all of its sites.');
		}

		if (!$groups->deleteGroupById($id)) {
			return $this->asFailure(Craft::t(Plugin::HANDLE, 'Couldn’t delete the group.'));
		}

		return $this->asSuccess(Craft::t(Plugin::HANDLE, 'Group deleted.'));
	}

	public function actionReorder(): Response
	{
		$this->requirePostRequest();
		$this->requireAcceptsJson();

		$ids = Json::decode((string)$this->request->getRequiredBodyParam('ids'));

		if (!is_array($ids)) {
			throw new BadRequestHttpException('Invalid group IDs');
		}

		Plugin::getInstance()->getGroups()->reorderGroups($ids);

		return $this->asSuccess();
	}

	/**
	 * The fields of a button, for the edit screen to add to its list: a new button's, or those of a button
	 * that is on the screen already and was given another action, which come with what it has filled in.
	 */
	public function actionButtonHtml(): Response
	{
		$this->requirePostRequest();
		$this->requireAcceptsJson();

		$key = (string)$this->request->getRequiredBodyParam('key');

		if (preg_match('/^[A-Za-z0-9_\-]+$/', $key) !== 1) {
			throw new BadRequestHttpException('Invalid button key');
		}

		$button = new Button();
		$values = $this->request->getBodyParam('buttons');
		$values = is_array($values) ? ($values[$key] ?? null) : null;

		if (is_array($values)) {
			$button->populate($values);
			// Kept so that a stored button is still itself when the group is saved
			$button->id = is_numeric($values['id'] ?? null) ? (int)$values['id'] : null;
		}

		// What the fields that differ by site say about it goes by the group's translation methods as they stand
		$methods = array_map(
			fn(string $name): string => self::translationMethod($this->request->getBodyParam($name), Group::DEFAULT_TRANSLATION_METHOD),
			['textTranslationMethod', 'valueTranslationMethod'],
		);

		$view = $this->getView();
		$html = $view->renderTemplate(Plugin::HANDLE . '/groups/_button.twig', [
			'button' => $button,
			'key' => $key,
			'expanded' => true,
			'translation' => self::translation(...$methods),
		], View::TEMPLATE_MODE_CP);

		return $this->asJson([
			'html' => $html,
			'headHtml' => $view->getHeadHtml(),
			'bodyHtml' => $view->getBodyHtml(),
		]);
	}

	/**
	 * The group as the front end would show it, from the edit screen's fields as they stand, saved or not.
	 */
	public function actionPreview(): Response
	{
		$this->requirePostRequest();
		$this->requireAcceptsJson();

		$group = $this->groupFromPost();

		// The preview is there to look at, so nothing holds the group back
		$rules = $group->getRules();
		$rules->scheduled = false;
		$rules->delay = 0;
		$rules->scrollPercent = 0;

		// And it is of one screen at a time: the one the editor asked for, with the place the group has on it
		$appearance = $group->getAppearance()->forScreen($this->request->getBodyParam('previewScreen') === 'mobile');

		// An animation is there to be seen too, so it starts right away
		$appearance->animationStart = AnimationStart::Shown->value;
		$appearance->animationWait = 0;

		$group->setAppearance($appearance);

		$plugin = Plugin::getInstance();
		$html = $plugin->getFrontend()->renderGroup($group);

		// The keyframes of an effect that was registered go along with the markup: the control panel has no
		// page of the site's to get them from
		$animation = $appearance->getAnimationInForce();
		$css = $animation !== null && trim($html) !== '' ? $plugin->getAnimations()->getCss($animation) : null;

		return $this->asJson([
			'html' => ($css !== null ? Html::style($css) : '') . $html,
		]);
	}

	/**
	 * Builds the group the edit screen posted: the stored one, on the site it was edited on, with the posted values on
	 * top, or a new one.
	 */
	private function groupFromPost(): Group
	{
		$groupId = $this->request->getBodyParam('groupId');
		$site = $this->postedSite();

		if ($groupId) {
			// Loaded afresh, so the groups the plugin has loaded stay as they are until this one has been saved
			$group = Group::find()->id((int)$groupId)->siteId($site->id)->status(null)->one();

			if ($group === null) {
				throw new BadRequestHttpException('Invalid group ID: ' . $groupId);
			}
		} else {
			$group = self::newGroup($site);
		}

		$group->title = trim((string)$this->request->getBodyParam('title', $group->title));
		$group->enabled = (bool)$this->request->getBodyParam('enabled', $group->enabled);

		$enabledForSite = $this->request->getBodyParam('enabledForSite');

		if ($enabledForSite !== null) {
			$group->setEnabledForSite((bool)$enabledForSite);
		}

		// The Sites tab, which only multi-site installs have
		$siteTargeting = $this->request->getBodyParam('siteTargeting');

		if (is_array($siteTargeting)) {
			$before = clone $group->getSiteTargeting();
			$group->getSiteTargeting()->setAttributes($siteTargeting);
			$group->getSiteTargeting()->keepUneditable($before, Craft::$app->getSites()->getEditableSiteIds());
		}

		// Sharing more brings what this site says to the others, so it's only for users who may edit them all
		$canShare = self::canEditAllSites($group);

		foreach (['textTranslationMethod', 'valueTranslationMethod'] as $name) {
			$method = $this->request->getBodyParam($name);

			if ($canShare && is_string($method)) {
				$group->$name = $method;
			}
		}

		$appearance = $this->request->getBodyParam('appearance');

		if (is_array($appearance)) {
			// The animation's design and the effects that come with Pro aren't Lite's to change either
			if (!Plugin::getInstance()->isPro()) {
				$appearance = array_diff_key($appearance, array_flip(Appearance::DESIGN));

				$effect = $appearance['animation'] ?? null;

				if (is_string($effect) && Plugin::getInstance()->getAnimations()->getAnimation($effect)?->pro) {
					unset($appearance['animation']);
				}
			}

			$group->getAppearance()->setAttributes($appearance);
		}

		$rules = $this->request->getBodyParam('rules');

		if (is_array($rules)) {
			// The rules that come with Pro aren't Lite's to change: they stay as they are stored
			if (!Plugin::getInstance()->isPro()) {
				$rules = array_diff_key($rules, array_flip(Rules::PRO_ATTRIBUTES));
			}

			$group->getRules()->setAttributes($rules);
		}

		$existing = [];

		foreach ($group->getButtons() as $button) {
			$existing[$button->id] = $button;
		}

		$buttons = [];
		$posted = $this->request->getBodyParam('buttons');

		// The buttons come in the order they are in on the screen, which is the order they're saved in
		foreach (is_array($posted) ? $posted : [] as $values) {
			if (!is_array($values)) {
				continue;
			}

			$id = is_numeric($values['id'] ?? null) ? (int)$values['id'] : null;
			$button = $id !== null && isset($existing[$id]) ? clone $existing[$id] : new Button();
			$button->populate($values);
			$buttons[] = $button;
		}

		$group->setButtons($buttons);

		return $group;
	}

	/**
	 * @return array<string, string[]> The errors of the group and of its parts, for requests that want them as data
	 */
	private function collectErrors(Group $group): array
	{
		$errors = $group->getErrors();

		foreach ($group->getAppearance()->getErrors() as $attribute => $messages) {
			$errors["appearance.$attribute"] = $messages;
		}

		foreach ($group->getRules()->getErrors() as $attribute => $messages) {
			$errors["rules.$attribute"] = $messages;
		}

		foreach ($group->getSiteTargeting()->getErrors() as $attribute => $messages) {
			$errors["siteTargeting.$attribute"] = $messages;
		}

		foreach ($group->getButtons() as $index => $button) {
			foreach ($button->getErrors() as $attribute => $messages) {
				$errors["buttons.$index.$attribute"] = $messages;
			}
		}

		return $errors;
	}

	/**
	 * @return Site The site the control panel asks for, which the user may edit, or the first one they may
	 * @throws ForbiddenHttpException for a user who may edit no site at all
	 */
	private function requestedSite(): Site
	{
		$site = Cp::requestedSite();

		if ($site === null) {
			throw new ForbiddenHttpException('User not authorized to edit content in any sites.');
		}

		return $site;
	}

	/**
	 * @return Site The site the edit screen posted the group for, which the user has to be allowed to edit
	 */
	private function postedSite(): Site
	{
		$siteId = $this->request->getBodyParam('siteId');
		$sites = Craft::$app->getSites();

		if ($siteId === null || $siteId === '') {
			$site = $sites->getPrimarySite();
		} else {
			$site = is_numeric($siteId) ? $sites->getSiteById((int)$siteId, true) : null;

			if ($site === null) {
				throw new BadRequestHttpException('Invalid site ID: ' . (is_scalar($siteId) ? $siteId : ''));
			}
		}

		if (!in_array($site->id, $sites->getEditableSiteIds(), false)) {
			throw new ForbiddenHttpException('User not authorized to edit content in this site.');
		}

		return $site;
	}

	/**
	 * @return Group A group that isn't saved yet: on every site, or on the one it's made on for a user who may not edit
	 *   them all
	 */
	private static function newGroup(Site $site): Group
	{
		$group = new Group(['siteId' => $site->id]);

		if (!SiteTargeting::isEditable('allSites', true, Craft::$app->getSites()->getEditableSiteIds())) {
			$group->getSiteTargeting()->setAttributes(['allSites' => false, 'sites' => [$site->uid]]);
		}

		return $group;
	}

	/**
	 * @return bool Whether the user may edit every site the group is stored on
	 */
	private static function canEditAllSites(Group $group): bool
	{
		return array_diff($group->getSavedSiteIds(), Craft::$app->getSites()->getEditableSiteIds()) === [];
	}

	private static function requireUser(): User
	{
		return Craft::$app->getUser()->getIdentity() ?? throw new ForbiddenHttpException('User not logged in.');
	}

	/**
	 * @return array<string, mixed> The site groups, languages and sites a group can be on, as checkbox options, and the
	 *   translation methods. A list with a single entry is left out: what it would pick, the sites pick as well. The
	 *   options that stand for a site the user may not edit are disabled.
	 */
	private static function siteOptions(): array
	{
		$sites = Craft::$app->getSites();
		$languages = SiteTargeting::languageOptions();
		$editable = $sites->getEditableSiteIds();
		$option = static fn(string $list, string $label, string $value): array => [
			'label' => $label,
			'value' => $value,
			'disabled' => !SiteTargeting::isEditable($list, [$value], $editable),
		];

		return [
			'canPickAllSites' => SiteTargeting::isEditable('allSites', true, $editable),
			'siteGroupOptions' => count($sites->getAllGroups()) > 1 ? array_map(
				static fn(SiteGroup $group): array => $option('siteGroups', Craft::t('site', $group->getName()), (string)$group->uid),
				$sites->getAllGroups(),
			) : [],
			'languageOptions' => count($languages) > 1 ? array_map(
				static fn(string $language, string $name): array => $option('languages', $name, $language),
				array_keys($languages),
				$languages,
			) : [],
			'siteOptions' => array_map(
				static fn(Site $site): array => $option('sites', $site->getUiLabel(), (string)$site->uid),
				$sites->getAllSites(true),
			),
			'translationMethodOptions' => array_map(
				static fn(string $method, string $label): array => ['label' => $label, 'value' => $method],
				array_keys(Group::translationMethodOptions()),
				Group::translationMethodOptions(),
			),
		];
	}

	/**
	 * @return array{texts: array{translatable: bool, description: string|null}, values: array{translatable: bool, description: string|null}}
	 *   Whether the fields of the texts and of the values differ by site, and how, for the indicator Craft shows by
	 *   a translatable field's label
	 */
	private static function translation(string $textMethod, string $valueMethod): array
	{
		$describe = static fn(string $method): array => [
			'translatable' => $method !== Field::TRANSLATION_METHOD_NONE,
			'description' => ElementHelper::translationDescription($method),
		];

		return [
			'texts' => $describe($textMethod),
			'values' => $describe($valueMethod),
		];
	}

	private static function translationMethod(mixed $method, string $default): string
	{
		return is_string($method) && in_array($method, Group::TRANSLATION_METHODS, true) ? $method : $default;
	}
}

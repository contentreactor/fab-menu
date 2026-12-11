<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Controllers;

use ContentReactor\FabMenu\Enums\AnimationStart;
use ContentReactor\FabMenu\Models\{
	Appearance,
	Button,
	Group,
	Rules,
};
use ContentReactor\FabMenu\Plugin;
use ContentReactor\FabMenu\Web\Assets\Cp\CpAsset;
use Craft;
use craft\enums\CmsEdition;
use craft\helpers\{
	Html,
	Json,
	UrlHelper,
};
use craft\models\UserGroup;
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
		$sites = Craft::$app->getSites();
		$isMultiSite = Craft::$app->getIsMultiSite();
		$groups = Plugin::getInstance()->getGroups();
		$all = $groups->getAllGroups();

		// Lite on a site with more groups than it shows. Which ones it leaves off goes by their place in the list,
		// and a drag changes that without a word to this screen. So every row says what it is in either place,
		// and the stylesheet goes by where the row is: see `.crfab-groups--held`.
		$held = count($groups->getAvailableGroups()) < count($all);
		$heldReason = Craft::t(Plugin::HANDLE, 'Off the site: FAB Menu Lite shows only the first group in the list.');

		// The table prints its cells as markup, so what goes into them is encoded here
		$tableData = array_map(static fn(Group $group): array => [
			'id' => $group->id,
			'title' => $group->name,
			'url' => $group->getCpEditUrl(),
			'status' => $group->enabled,
			'place' => $held
				? Html::tag('span', Html::encode($group->enabled ? Craft::t('app', 'Live') : Craft::t('app', 'Disabled')), ['class' => 'crfab-held__first'])
					. Html::tag('span', Html::encode($heldReason), ['class' => 'crfab-held__rest'])
				: null,
			'buttons' => count($group->getButtons()),
			'position' => Html::encode($group->getAppearance()->getPosition()->label()),
			'site' => Html::encode($group->getSite()?->getUiLabel() ?? Craft::t(Plugin::HANDLE, 'All sites')),
		], $all);

		$this->view->registerAssetBundle(CpAsset::class);

		return $this->renderTemplate(Plugin::HANDLE . '/groups/_index.twig', [
			'tableData' => $tableData,
			'isMultiSite' => $isMultiSite && count($sites->getAllSites()) > 1,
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

		if ($group === null) {
			if ($groupId !== null) {
				$group = $plugin->getGroups()->getGroupById($groupId);

				if ($group === null) {
					throw new NotFoundHttpException('Group not found');
				}
			} else {
				if (!$plugin->getGroups()->canCreateGroup()) {
					throw new ForbiddenHttpException(Plugin::liteMessage());
				}

				$group = new Group();
			}
		}

		$isNew = $group->id === null;
		$title = $isNew ? Craft::t(Plugin::HANDLE, 'Create a new group') : $group->name;

		$this->view->registerAssetBundle(CpAsset::class);

		$variables = [
			'group' => $group,
			'appearance' => $group->getAppearance(),
			'rules' => $group->getRules(),
			'isNew' => $isNew,
			'isPro' => $plugin->isPro(),
			// The effects of an animation the edition has, and the ones it shows out of reach
			'animationOptions' => $plugin->getAnimations()->getOptions(),
			'available' => $plugin->getGroups()->isAvailable($group),
			// Craft only tells users apart by group from its Pro edition up
			'userGroupOptions' => array_map(
				static fn(UserGroup $userGroup): array => ['label' => $userGroup->name, 'value' => $userGroup->uid],
				Craft::$app->edition->value >= CmsEdition::Pro->value ? Craft::$app->getUserGroups()->getAllGroups() : [],
			),
		];

		$response = $this->asCpScreen()
			->title($title)
			->selectedSubnavItem('groups')
			->addCrumb(Craft::t(Plugin::HANDLE, 'FAB Menu'), UrlHelper::cpUrl(Plugin::HANDLE))
			->action(Plugin::HANDLE . '/groups/save')
			->redirectUrl(UrlHelper::cpUrl(Plugin::HANDLE))
			// What Ctrl/Command + S does: a screen only gets that shortcut from an action that asks for it
			->addAltAction(Craft::t('app', 'Save and continue editing'), [
				'redirect' => Plugin::HANDLE . '/groups/{id}',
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
			])
			->contentTemplate(Plugin::HANDLE . '/groups/_edit.twig', $variables)
			->metaSidebarTemplate(Plugin::HANDLE . '/groups/_sidebar.twig', $variables);

		if (!$isNew) {
			$response->addAltAction(Craft::t('app', 'Delete'), [
				'action' => Plugin::HANDLE . '/groups/delete',
				'redirect' => Plugin::HANDLE,
				'destructive' => true,
				'confirm' => Craft::t(Plugin::HANDLE, 'Are you sure you want to delete “{name}” and its buttons?', [
					'name' => $group->name,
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

		if (!Plugin::getInstance()->getGroups()->deleteGroupById($id)) {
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

		$view = $this->getView();
		$html = $view->renderTemplate(Plugin::HANDLE . '/groups/_button.twig', [
			'button' => $button,
			'key' => $key,
			'expanded' => true,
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
	 * Builds the group the edit screen posted: the stored one with the posted values on top, or a new one.
	 */
	private function groupFromPost(): Group
	{
		$groups = Plugin::getInstance()->getGroups();
		$groupId = $this->request->getBodyParam('groupId');

		if ($groupId) {
			$stored = $groups->getGroupById((int)$groupId);

			if ($stored === null) {
				throw new BadRequestHttpException('Invalid group ID: ' . $groupId);
			}

			// The stored group stays as it is until the posted one has been saved
			$group = clone $stored;
			$group->setAppearance(clone $stored->getAppearance());
			$group->setRules(clone $stored->getRules());
		} else {
			$group = new Group();
		}

		$siteId = $this->request->getBodyParam('siteId');

		$group->name = trim((string)$this->request->getBodyParam('name', $group->name));
		$group->enabled = (bool)$this->request->getBodyParam('enabled', $group->enabled);
		$group->siteId = is_numeric($siteId) ? (int)$siteId : null;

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

		foreach ($group->getButtons() as $index => $button) {
			foreach ($button->getErrors() as $attribute => $messages) {
				$errors["buttons.$index.$attribute"] = $messages;
			}
		}

		return $errors;
	}
}

# Release Notes for FAB Menu

## 1.2.1 - 2026-12-24

### Changed
- A new group made by a user who can't edit every site starts out on the site it's made on, rather than
  on all sites.

### Fixed
- Users who can edit only some of the sites could delete groups from the others. Deleting a group now
  takes permission to edit every site it's on.
- They could also put groups on sites they can't edit, take them off, and change how a group's texts and
  values are shared, which could overwrite what it says on those sites. The Sites tab now leaves them
  only what they have permission for.

## 1.2.0 - 2026-12-24

### Added
- Groups for the sites you pick: every site, or the sites of the site groups, the languages and the
  sites ticked on a group's new **Sites** tab, which multi-site installs have. A site that joins one
  of those site groups or takes one of those languages gets the group, and a site that leaves loses
  it.
- What a group says can differ from site to site: its name, its group label, and its buttons'
  labels, values and texts like an email's subject. Each group says how its texts are shared and how
  its buttons' values are, the way Craft's own fields do, and the fields wear Craft's language
  indicator. A new group's are its own on each site: what it says on one site is saved there and
  nowhere else, until it's told to share.
- Craft's site menu on a group's screen, to edit the group on each of its sites, and a status for
  each site next to the one for all of them.
- Option fields of actions can say whether they differ by site, with `translatable`. Text and
  textarea options do unless they say otherwise.
- A button can show its label its own way, on hover, always or never, rather than the way its group
  does.
- An outline around the buttons, in a width and a color, which buttons can have one of their own.
- A size for the shadow, small, medium or large, and a color for it. Browsers from before 2023, which
  can't mix colors, show it in black.

### Changed
- Groups are elements now: `ContentReactor\FabMenu\Elements\Group` takes the place of
  `ContentReactor\FabMenu\Models\Group`, in the plugin's events too. A group's `name` is its `title`,
  its `siteId` is the site it was loaded for, and `getSiteTargeting()` has the sites it picks. The
  methods of the `Groups` service that find groups take a site ID.
- The update makes the groups elements. Each keeps its UID, so the IDs of the main buttons of menus
  (`crfab-trigger-<UID>`) stay the same, but gets a new ID: a template that prints a group by its ID
  needs the new one, or better its UID. A group that was on one site picks that site. Every site a
  group is on starts out with what it said, and its texts differ by language from then on, while its
  values stay the same on every site. The update runs only on installs of 1.1 or 1.0.
- The **Site** setting of a group is gone, for the Sites tab.
- `renderGroup()` prints a group with what it says on the current site, and nothing for a group that
  isn't on it.
- On multi-site installs, editing groups takes permission to edit a site, as it does for entries. A group
  is edited on one site at a time, which has to be one the user may edit.
- The Appearance tab puts how the buttons look under four headings: Buttons, Labels, Shadow and
  Outline. The stacking order moved up, next to the position and the distances.
- The **Drop shadow** switch is now the **Shadow** setting. Groups that had the shadow on have the
  medium one, which is the one they had.
- When a label shows is up to each button now: the stylesheet goes by the
  `crfab-button--label-<hover|always|never>` class every button has, the main button included, rather
  than by the group's `crfab--labels-*`. A project's own `group.twig` keeps working as long as it
  prints the buttons' `attributes`, as the plugin's does.
- A group is deleted from every site at once.

## 1.1.0 - 2026-12-18

### Added
- A skip link for each group, which shows only while it has the focus and takes keyboard users
  straight to the group from the start of the page. It says “Skip to:” and the group's name, in the
  site's language, and finds its place by itself: right after the site's own skip links, or at the
  very start of the page where there are none. The new `skipLink` setting switches it off.
- Room at the bottom of the screen for the groups there, so that what the Tab key moves to doesn't
  end up behind their buttons, and a scroll for what does all the same. A page that ends too soon for
  that gets the room it lacks at its end, once the focus needs it. The new `keepFocusVisible` setting
  switches it off, and `--crfab-scroll-padding` sets the room a page keeps.
- The main button of a menu has an ID, `crfab-trigger-<the group's UID>`.
- `Action::defaultLabel()`, for actions that say what a button without a label says on the site.

### Changed
- A menu is no longer a group with a name of its own for screen readers, which read its name twice:
  once for the group and once for its main button. Stacks are still a group by that name.
- A stack has a label too, for screen readers: the field that was the main button label is the group
  label now, and is there for either layout.
- A group's name is no longer only for the control panel: its skip link says it on the site, through
  the site's own translations. A name meant only for the people who edit the groups may want another
  look.
- A button without a label says what pressing it does, like “Call” or “Send an email”, rather than
  the name of its action. The label field shows it while it is blank.

### Fixed
- A menu closes when the Tab key leaves its last button for the browser itself, which is where the
  focus goes from the end of a page.

## 1.0.0 - 2026-12-11

### Added
- Groups of floating buttons for the front end, managed in a control panel section of their own, with
  a live preview on the group's screen.
- Eleven things a button can do: link somewhere, start a phone call, an email or a text message, open
  a chat on WhatsApp, Telegram or Messenger, scroll back to the top, share the page, copy a text or
  the page's link, and print the page.
- Menus that open from one main button, on click or on hover, and stacks that show every button, in
  eight positions (the four corners and the middle of the four edges), vertical or horizontal.
- A place of its own on mobile for groups that need one: another position, direction and distances
  for screens narrower than the breakpoint, behind a switch that has mobile follow desktop by default.
- Sizes, shapes, colors, label modes, a shadow and three attention animations per group, and an icon
  and colors per button. 36 icons ship with the plugin.
- Icons of the project's own, from a folder of SVG files, which join the ones the plugin ships with or
  take their place.
- Visibility rules per group: devices, guests or logged-in users, the user groups of logged-in users,
  URI patterns, a date range, opening hours in the site's time zone, a delay, a scroll distance, and
  the site on multi-site installs.
- Groups that wait for a scroll distance go away again above it, unless they are set to stay.
- `craft.fabMenu.render()` and `craft.fabMenu.renderGroup()` for templates that place
  the buttons themselves, and a `_fab-menu/group.twig` site template that replaces the markup.
- Settings for adding the buttons to every page, loading the stylesheet, the desktop breakpoint,
  pushing clicks to the data layer and the project's icon folder, all overridable from
  `config/fab-menu.php`.
- A `FabMenu` object in the browser to open, close and initialize groups and to register
  behaviors, and `crfab:show`, `crfab:hide`, `crfab:open`, `crfab:close` and `crfab:click` events.
- Events to register actions, icons and attention animations, to step in before and after a group is
  saved or deleted, to change whether a group is shown, and to change its markup.
- English, German and Serbian (Latin) translations.
- Two editions: Lite, with one group, and Pro, with as many groups as a site needs, dates, opening
  hours, clicks pushed to the data layer and the Attention Animation Designer. On Lite, the groups a
  site has beyond the first are kept, and the list grays them out and says why they are off the site.
- The Attention Animation Designer of the Pro edition: five more effects (shake, swing, tada,
  heartbeat and rubber band), and for each animation the length and strength of a run, the pause
  between runs and their number, a start when the group appears or when the visitor is idle, and an
  end once the group has been used.

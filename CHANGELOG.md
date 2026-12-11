# Release Notes for FAB Menu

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

# Design system

How the website looks and is put together. The screens were first drawn in Doop: [UGG Records System, web redesign](https://doop.design/c/lrGF5GfKdv).

## Where things are

| Part | File |
|---|---|
| Colours, type, spacing and every pattern | `web/public/assets/css/app.css`; the values are at the top |
| Components | `web/app/includes/components.php` |
| Page shell and menus | `web/app/includes/layout.php` |
| List, form and record pages of every kind of record | `web/app/includes/record_pages.php` |
| Behaviour that needs a script | `web/public/assets/js/app.js` |

These files hold no business rules. What a person may see or do is decided in `web/app/policies` and `web/app/domain`; the menu only leaves out what those would refuse.

## Navigation

`SECTIONS` and `MENU_GROUPS` in `layout.php` are the only place that names, orders and groups the menu. One menu is drawn three ways:

| Window width | Menu |
|---|---|
| Under 640 px (phone) | Bar at the bottom with up to four main sections, and Menu for everything. The pages of a section are in a list above the title |
| 640 to 1023 px (tablet) | Narrow column with icon and label |
| 1024 px and wider (desktop) | Full column with group headings |

The current section and page carry `aria-current`, not only a colour. All menus work without scripts.

## Components

`button`, `link_button`, `badge`, `notice`, `card`, `stat_card`, `details_list`, `row_list`, `data_table`, `filter_bar`, `select_field`, `filter_field`, `disclosure`, `checklist`, `pagination`, `empty_state`, `icon`.

- Text arguments are escaped by the component. Arguments whose name ends in `Html`, and table cells, are not: escape them with `e()`.
- `data_table` becomes a list of cards when its own space is narrow, with the column name beside each value.
- An action that cannot be undone gets `confirm_attributes()`, which asks in a dialog first. Without scripts the form still works, and the server checks everything again.
- The security policy blocks inline styles and scripts. Use a class.

## Rules

- A status always has words, never only a colour. Text contrast is at least 4.5 to 1.
- Buttons, fields and the phone menu are at least 44 px high. Everything that can be pressed shows an outline when focused.
- Movement is switched off for people who ask their device for less motion.
- Icons are decoration beside words. An icon alone needs a label: `icon('bell', 'Notices')`. No emoji.
- To add an icon, follow the note at the top of `web/cli/icons.php`.

## Licences

- Font: Figtree, SIL Open Font License 1.1, in `web/public/assets/fonts/LICENSE.txt`.
- Icons: Lucide, ISC License, in `web/public/assets/icons-LICENSE.txt`.

Both are served from our own server. Nothing is loaded from elsewhere. The gold "UGG" mark stands in until the group supplies its logo.

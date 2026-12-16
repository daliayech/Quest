# Quest

Gamified freelance and social platform for creators and companies, built on WordPress.

This repository is the site's `wp-content` folder. Only Quest's own code is tracked:

- `plugins/quest-core`: all logic and data (roles, quests, trades, reviews, XP, coins, search, payments, REST API)
- `themes/quest-theme`: the look (pages, profiles, quest board, feed, game-style UI), RTL-ready for Arabic

## Local setup

1. Create a site in [Local](https://localwp.com/) (PHP 8.2+, nginx, MySQL 8).
2. Put these two folders in the site's `app/public/wp-content/`.
3. In WP Admin, activate the **Quest Core** plugin and the **Quest** theme.

Languages: English, French, Arabic (text domains `quest-core` and `quest-theme`).

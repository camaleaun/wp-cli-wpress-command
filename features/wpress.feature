Feature: Import an All-in-One WP Migration .wpress backup without the plugin

  Scenario: The SQL is written with the backup's own prefix and the active plugins and theme
    Given an empty directory
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","SiteURL":"https://old.example","Database":{"Prefix":"old_"},"Plugins":["akismet/akismet.php"],"Template":"twentytwentyfive","Stylesheet":"twentytwentyfive"}
      """
    And a src/database.sql file:
      """
      CREATE TABLE `SERVMASK_PREFIX_options` (`option_name` varchar(191), `option_value` longtext);
      INSERT INTO `SERVMASK_PREFIX_options` VALUES ('SERVMASK_PREFIX_user_roles','a:0:{}');
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql`
    And I run `wp wpress sql backup.wpress out.sql`
    Then STDOUT should contain:
      """
      Success: Wrote out.sql
      """
    And STDOUT should contain:
      """
      prefix old_)
      """
    And the out.sql file should contain:
      """
      CREATE TABLE `old_options`
      """
    And the out.sql file should contain:
      """
      'old_user_roles'
      """
    And the out.sql file should not contain:
      """
      SERVMASK_PREFIX_
      """
    And the out.sql file should contain:
      """
      UPDATE `old_options` SET `option_value` = 'a:1:{i:0;s:19:"akismet/akismet.php";}' WHERE `option_name` = 'active_plugins';
      """
    And the out.sql file should contain:
      """
      UPDATE `old_options` SET `option_value` = 'twentytwentyfive' WHERE `option_name` = 'template';
      """

  Scenario: --prefix overrides the backup's prefix and the default output is database.sql
    Given an empty directory
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/database.sql file:
      """
      CREATE TABLE `SERVMASK_PREFIX_posts` (`ID` int);
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql`
    And I run `wp wpress sql backup.wpress --prefix=wp_`
    Then STDOUT should contain:
      """
      Success: Wrote database.sql
      """
    And the database.sql file should contain:
      """
      CREATE TABLE `wp_posts`
      """
    And the database.sql file should not contain:
      """
      old_
      """

  Scenario: An existing output file is only overwritten with --force
    Given an empty directory
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/database.sql file:
      """
      CREATE TABLE `SERVMASK_PREFIX_posts` (`ID` int);
      """
    And a out.sql file:
      """
      keep me
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql`
    And I try `wp wpress sql backup.wpress out.sql`
    Then STDERR should contain:
      """
      Error: out.sql exists; use --force to overwrite it.
      """
    And the return code should be 1
    And the out.sql file should contain:
      """
      keep me
      """

    When I run `wp wpress sql backup.wpress out.sql --force`
    Then the out.sql file should contain:
      """
      CREATE TABLE `old_posts`
      """

  Scenario: Invalid input is refused
    Given an empty directory
    And a notes.txt file:
      """
      Not a backup.
      """
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """

    When I try `wp wpress sql notes.txt out.sql --prefix='bad-prefix'`
    Then STDERR should contain:
      """
      Error: Invalid prefix: bad-prefix
      """
    And the return code should be 1

    When I try `wp wpress sql notes.txt out.sql`
    Then STDERR should contain:
      """
      is it a .wpress?
      """
    And the return code should be 1

    When I try `wp wpress sql missing.wpress out.sql`
    Then STDERR should contain:
      """
      Error: Cannot read missing.wpress.
      """
    And the return code should be 1

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json`
    And I try `wp wpress sql backup.wpress out.sql`
    Then STDERR should contain:
      """
      Error: No database.sql in this file.
      """
    And the return code should be 1
    And the out.sql file should not exist

  # `wp db import` on SQLite hands the dump to the sqlite3 binary, which skips MySQL CREATE TABLE statements.
  @skip-sqlite
  Scenario: A backup is imported into a site: long paths, database, URLs, plugins and theme
    Given a WP install
    And I run `wp option get home`
    And save STDOUT as {HOME}
    And I run `wp option get stylesheet`
    And save STDOUT as {THEME}
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","SiteURL":"https://old.example","Database":{"Prefix":"old_"},"Plugin":{"Version":"7.114"},"WordPress":{"Version":"7.1"},"Plugins":["akismet/akismet.php"],"Template":"{THEME}","Stylesheet":"{THEME}"}
      """
    And a src/database.sql file:
      """
      DROP TABLE IF EXISTS `SERVMASK_PREFIX_wpress_test`;
      CREATE TABLE `SERVMASK_PREFIX_wpress_test` (`id` int NOT NULL AUTO_INCREMENT, `content` longtext, PRIMARY KEY (`id`));
      INSERT INTO `SERVMASK_PREFIX_wpress_test` (`content`) VALUES ('https://old.example/about/');
      INSERT INTO `SERVMASK_PREFIX_wpress_test` (`content`) VALUES ('{"url":"https:\\/\\/old.example\\/about\\/"}');
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = 'https://old.example' WHERE `option_name` IN ('siteurl','home');
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = 'a:0:{}' WHERE `option_name` = 'active_plugins';
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = '' WHERE `option_name` IN ('template','stylesheet');
      """
    And a src/long.txt file:
      """
      Full name kept.
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql plugins/wpress-long-path-regression/assets/fonts/platypi/variable-fonts/Platypi-Italic-VariableFont_wght.txt=src/long.txt`
    And I run `wp wpress import backup.wpress --yes`
    Then STDOUT should contain:
      """
      Backup from https://old.example (All-in-One WP Migration 7.114, WordPress 7.1).
      """
    And STDOUT should contain:
      """
      Extracted 1 files
      """
    And STDOUT should contain:
      """
      Success: Imported.
      """
    And the wp-content/plugins/wpress-long-path-regression/assets/fonts/platypi/variable-fonts/Platypi-Italic-VariableFont_wght.txt file should contain:
      """
      Full name kept.
      """

    When I run `wp option get home`
    Then STDOUT should be:
      """
      {HOME}
      """

    When I run `wp eval 'global $wpdb; echo implode( "\n", $wpdb->get_col( "SELECT content FROM {$wpdb->prefix}wpress_test ORDER BY id" ) );'`
    Then STDOUT should contain:
      """
      {HOME}/about/
      """
    And STDOUT should contain:
      """
      \/about\/
      """
    And STDOUT should not contain:
      """
      old.example
      """

    When I run `wp plugin list --status=active --field=name`
    Then STDOUT should contain:
      """
      akismet
      """

    When I run `wp option get template`
    Then STDOUT should be:
      """
      {THEME}
      """

  Scenario: --skip-db extracts only the files
    Given a WP install
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/database.sql file:
      """
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = 'From the backup' WHERE `option_name` = 'blogname';
      """
    And a src/file.txt file:
      """
      Extracted.
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql plugins/wpress-test/file.txt=src/file.txt`
    And I run `wp wpress import backup.wpress --skip-db --yes`
    Then the wp-content/plugins/wpress-test/file.txt file should exist

    When I run `wp option get blogname`
    Then STDOUT should not contain:
      """
      From the backup
      """

  @skip-sqlite
  Scenario: --skip-files imports only the database
    Given a WP install
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/database.sql file:
      """
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = 'From the backup' WHERE `option_name` = 'blogname';
      """
    And a src/file.txt file:
      """
      Extracted.
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql plugins/wpress-test/file.txt=src/file.txt`
    And I run `wp wpress import backup.wpress --skip-files --yes`
    Then the wp-content/plugins/wpress-test directory should not exist

    When I run `wp option get blogname`
    Then STDOUT should be:
      """
      From the backup
      """

  @skip-sqlite
  Scenario: --keep-prefix uses the backup's table prefix and sets it in wp-config.php
    Given a WP install
    And I run `wp option get home`
    And save STDOUT as {HOME}
    And I run `wp option get stylesheet`
    And save STDOUT as {THEME}
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","SiteURL":"https://old.example","Database":{"Prefix":"old_"},"Template":"{THEME}","Stylesheet":"{THEME}"}
      """
    And a src/database.sql file:
      """
      DROP TABLE IF EXISTS `SERVMASK_PREFIX_options`;
      CREATE TABLE `SERVMASK_PREFIX_options` (`option_id` bigint unsigned NOT NULL AUTO_INCREMENT, `option_name` varchar(191) NOT NULL DEFAULT '', `option_value` longtext NOT NULL, `autoload` varchar(20) NOT NULL DEFAULT 'yes', PRIMARY KEY (`option_id`), UNIQUE KEY `option_name` (`option_name`));
      INSERT INTO `SERVMASK_PREFIX_options` (`option_name`, `option_value`) VALUES ('siteurl','https://old.example'), ('home','https://old.example'), ('blogname','Old prefix'), ('active_plugins','a:0:{}'), ('template',''), ('stylesheet','');
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql`
    And I run `wp wpress import backup.wpress --keep-prefix --yes`
    Then STDOUT should contain:
      """
      Setting $table_prefix to old_ in wp-config.php (was wp_).
      """

    When I run `wp config get table_prefix`
    Then STDOUT should be:
      """
      old_
      """

    When I run `wp option get home`
    Then STDOUT should be:
      """
      {HOME}
      """

    When I run `wp option get blogname`
    Then STDOUT should be:
      """
      Old prefix
      """

  @require-sqlite
  Scenario: On a SQLite site the database import is refused before anything changes
    Given a WP install
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/database.sql file:
      """
      UPDATE `SERVMASK_PREFIX_options` SET `option_value` = 'From the backup' WHERE `option_name` = 'blogname';
      """
    And a src/file.txt file:
      """
      Extracted.
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json database.sql=src/database.sql plugins/wpress-test/file.txt=src/file.txt`
    And I try `wp wpress import backup.wpress --yes`
    Then STDERR should contain:
      """
      Error: This site's database is SQLite
      """
    And STDERR should contain:
      """
      wp wpress sql <file>
      """
    And the return code should be 1
    And the wp-content/plugins/wpress-test directory should not exist

    When I run `wp option get blogname`
    Then STDOUT should not contain:
      """
      From the backup
      """

  Scenario: Paths that leave wp-content are skipped
    Given a WP install
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"}}
      """
    And a src/file.txt file:
      """
      Content.
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json ../evil.txt=src/file.txt plugins/wpress-test/file.txt=src/file.txt`
    And I try `wp wpress import backup.wpress --skip-db --yes`
    Then STDERR should contain:
      """
      Warning: Skipped unsafe path: ../evil.txt
      """
    And the return code should be 0
    And the evil.txt file should not exist
    And the wp-content/plugins/wpress-test/file.txt file should exist

  Scenario: A password protected backup is refused
    Given a WP install
    And a src/package.json file:
      """
      {"HomeURL":"https://old.example","Database":{"Prefix":"old_"},"Encrypted":true,"EncryptedSignature":"x"}
      """

    When I run `php {PROJECT_DIR}/features/make-wpress.php backup.wpress package.json=src/package.json`
    And I try `wp wpress import backup.wpress --yes`
    Then STDERR should contain:
      """
      Error: This backup is password protected; not supported.
      """
    And the return code should be 1

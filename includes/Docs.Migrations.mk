migrations-docs-update-readme-copyright-to-unicode-and-year: #### Convert readme copyright symbol to Unicode and update year ##*I*##
	($(DOCKER_RUN) php -r '$$file = "README.md"; $$currentYear = date("Y"); if (!file_exists($$file)) {exit;} $$content = file_get_contents($$file); $$content = str_replace("Copyright (c)", "Copyright ©", $$content); foreach (range(2000, 2100) as $$year) { $$content = str_replace("Copyright $$year ", "Copyright $$currentYear ", $$content); } file_put_contents($$file, $$content);' || true)

migrations-docs-update-readme-copyright-unicode-year-to-current: #### Update readme copyright year (unicode symbol) to current ##*I*##
	($(DOCKER_RUN) php -r '$$file = "README.md"; $$copyRight = "Copyright © "; $$currentYear = date("Y"); if (!file_exists($$file)) {exit;} $$content = file_get_contents($$file); foreach (range(2000, 2100) as $$year) { $$content = str_replace($$copyRight . $$year,  $$copyRight . $$currentYear, $$content); } file_put_contents($$file, $$content);' || true)

migrations-docs-update-etc-readme-template-copyright-to-unicode-and-year: #### Convert readme template copyright symbol to Unicode and update year ##*I*##
	($(DOCKER_RUN) php -r '$$file = "etc/README.md.twig"; $$currentYear = date("Y"); if (!file_exists($$file)) {exit;} $$content = file_get_contents($$file); $$content = str_replace("Copyright (c)", "Copyright ©", $$content); foreach (range(2000, 2100) as $$year) { $$content = str_replace("Copyright $$year ", "Copyright $$currentYear ", $$content); } file_put_contents($$file, $$content);' || true)

migrations-docs-update-etc-readme-template-copyright-unicode-year-to-current: #### Update readme template copyright year (unicode symbol) to current ##*I*##
	($(DOCKER_RUN) php -r '$$file = "etc/README.md.twig"; $$copyRight = "Copyright © "; $$currentYear = date("Y"); if (!file_exists($$file)) {exit;} $$content = file_get_contents($$file); foreach (range(2000, 2100) as $$year) { $$content = str_replace($$copyRight . $$year,  $$copyRight . $$currentYear, $$content); } file_put_contents($$file, $$content);' || true)

migrations-docs-create-license-when-it-doesnt-exists: #### Create license when it doesn't exists ##*I*##
	($(DOCKER_RUN) php -r '$$licenseFile = "LICENSE"; $$composerFIle = "composer.json"; if (file_exists($$licenseFile)) {exit;} if (file_exists($$composerFIle)) {$$json = json_decode(file_get_contents($$composerFIle), true); if (array_key_exists("license", $$json)) {if ($$json["license"] === "proprietary") {exit;}}}  file_put_contents($$licenseFile, base64_decode("base64(LICENSE)"));' || true)

migrations-docs-update-license-copyright-c-year-to-current: #### Update license copyright year to current ##*I*##
	($(DOCKER_RUN) php -r '$$licenseFile = "LICENSE"; $$copyRight = "Copyright © "; $$currentYear = date("Y"); if (!file_exists($$licenseFile)) {exit;} $$licenseContents = file_get_contents($$licenseFile); foreach (range(2000, 2100) as $$year) { $$licenseContents = str_replace($$copyRight . $$year,  $$copyRight . $$currentYear, $$licenseContents); } file_put_contents($$licenseFile, $$licenseContents); ' || true)

migrations-docs-update-license-copyright-year-to-current: #### Update license copyright year to current ##*I*##
	($(DOCKER_RUN) php -r '$$licenseFile = "LICENSE"; $$copyRight = "Copyright "; $$currentYear = date("Y"); if (!file_exists($$licenseFile)) {exit;} $$licenseContents = file_get_contents($$licenseFile); foreach (range(2000, 2100) as $$year) { $$licenseContents = str_replace($$copyRight . $$year,  $$copyRight . $$currentYear, $$licenseContents); } file_put_contents($$licenseFile, $$licenseContents); ' || true)

migrations-docs-enforce-contributing-md-contents: #### Enforce CONTRIBUTING.md contents ##*I*##
	($(DOCKER_RUN) php -r '$$contributingFile = "CONTRIBUTING.md"; $$contributingContents = base64_decode("base64(CONTRIBUTING-md)"); file_put_contents($$contributingFile, str_replace(["[repo]"], [basename(__DIR__)], $$contributingContents)); ' || true)

migrations-docs-create-documentation-markdownlint-config-if-not-exists: #### Create `etc/qa/documentation.markdownlint-cli2.yaml` when missing ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/documentation.markdownlint-cli2.yaml"; if (file_exists($$configFile)) {exit;} if (!is_dir("etc/qa")) {mkdir("etc/qa", 0777, true);} file_put_contents($$configFile, base64_decode("base64(documentation.markdownlint-cli2.yaml)"));' || true)

migrations-docs-create-lychee-config-if-not-exists: #### Create `etc/qa/lychee.toml` when missing ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/lychee.toml"; if (file_exists($$configFile)) {exit;} if (!is_dir("etc/qa")) {mkdir("etc/qa", 0777, true);} file_put_contents($$configFile, base64_decode("base64(lychee.toml)"));' || true)

migrations-docs-prepend-lychee-timeout-if-missing: #### Prepend Lychee timeout 120 to etc/qa/lychee.toml when missing ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/lychee.toml"; $$line = "timeout = 120\n"; if (!file_exists($$configFile)) {exit;} $$content = file_get_contents($$configFile); if (!is_string($$content) || preg_match("/^\s*timeout\s*=/m", $$content)) {exit;} file_put_contents($$configFile, $$line . $$content);' || true)

migrations-docs-prepend-lychee-max-retries-if-missing: #### Prepend Lychee max_retries 6 to etc/qa/lychee.toml when missing ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/lychee.toml"; $$line = "max_retries = 6\n"; if (!file_exists($$configFile)) {exit;} $$content = file_get_contents($$configFile); if (!is_string($$content) || preg_match("/^\s*max_retries\s*=/m", $$content)) {exit;} file_put_contents($$configFile, $$line . $$content);' || true)

migrations-docs-prepend-lychee-retry-wait-time-if-missing: #### Prepend Lychee retry_wait_time 3 to etc/qa/lychee.toml when missing ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/lychee.toml"; $$line = "retry_wait_time = 3\n"; if (!file_exists($$configFile)) {exit;} $$content = file_get_contents($$configFile); if (!is_string($$content) || preg_match("/^\s*retry_wait_time\s*=/m", $$content)) {exit;} file_put_contents($$configFile, $$line . $$content);' || true)

migrations-docs-enforce-cspell-config-contents: #### Enforce `etc/qa/cspell.json` contents ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/cspell.json"; if (!is_dir("etc/qa")) {mkdir("etc/qa", 0777, true);} file_put_contents($$configFile, base64_decode("base64(cspell.json)"));' || true)

migrations-docs-enforce-vale-config-contents: #### Enforce `etc/qa/vale.ini` contents ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/vale.ini"; if (!is_dir("etc/qa")) {mkdir("etc/qa", 0777, true);} file_put_contents($$configFile, base64_decode("base64(vale.ini)"));' || true)

migrations-docs-enforce-vale-vocab-contents: #### Enforce `etc/qa/vale-vocab.txt` contents ##*I*##
	($(DOCKER_RUN) php -r '$$configFile = "etc/qa/vale-vocab.txt"; if (!is_dir("etc/qa")) {mkdir("etc/qa", 0777, true);} file_put_contents($$configFile, base64_decode("base64(vale-vocab.txt)"));' || true)

migrations-docs-enrich-qa-wordlists-with-php-symbols: #### Merge PHP symbol and Composer package names into etc/qa documentation wordlists ##*I*##
	($(DOCKER_RUN) php -r '$$autoload = getcwd() . "/vendor/autoload.php"; if (!is_file($$autoload)) {exit;} require $$autoload; \WyriHaximus\Makefiles\Documentation\WordlistDocumentationConfigSync::enrichQaWordlistsWithPhpSymbols(getcwd());' || true)

migrations-docs-sync-wordlist-to-qa-wordlists: #### Merge etc/wordlist.txt into etc/qa documentation wordlists ##*I*##
	($(DOCKER_RUN) php -r '$$autoload = getcwd() . "/vendor/autoload.php"; if (!is_file($$autoload)) {exit;} require $$autoload; \WyriHaximus\Makefiles\Documentation\WordlistDocumentationConfigSync::syncWordlistToQaWordlists(getcwd());' || true)

migrations-docs-create-vale-vocab-symlink-if-not-exists: #### Create WyriHaximus Vale vocab symlink when missing or a regular file ##*I*##
	($(DOCKER_RUN) php -r '$$link = "etc/qa/vale/styles/config/vocabularies/WyriHaximus/accept.txt"; if (is_link($$link)) {exit;} if (is_file($$link)) {unlink($$link);} if (!is_dir(dirname($$link))) {mkdir(dirname($$link), 0777, true);} symlink("../../../../../vale-vocab.txt", $$link);' || true)

migrations-docs-update-readme-github-actions-badge-yml-to-yaml: #### Update GitHub Actions badge workflow file extension from `.yml` to `.yaml` in `README.md` ##*I*##
	($(DOCKER_RUN) php -r '$$readmeFile = "README.md"; if (!file_exists($$readmeFile)) {exit;} $$readmeContents = file_get_contents($$readmeFile); if (!is_string($$readmeContents)) {exit;} if (str_contains($$readmeContents, "[![") && str_contains($$readmeContents, "badge.svg")) { $$readmeContents = preg_replace_callback("#(https://github\.com/[^/\s\)]+/[^/\s\)]+/actions/workflows/[^/\s\)\?]+)\.yml#", function($$m) { return $$m[1] . ".yaml"; }, $$readmeContents); file_put_contents($$readmeFile, $$readmeContents); }' || true)

migrations-docs-update-agents-phpunit-version: #### Update PHPUnit version in AGENTS.md dataproviders link to match installed version ##*I*##
	($(DOCKER_RUN) php -r '$$agentsFile = "AGENTS.md"; if (!file_exists($$agentsFile)) {exit;} $$agentsContents = file_get_contents($$agentsFile); if (!is_string($$agentsContents)) {exit;} $$versionLine = trim(shell_exec("composer show phpunit/phpunit 2>/dev/null | grep versions")); if (!$$versionLine) {exit;} if (!preg_match("/^\s*versions\s*:\s*\*\s*(\d+)\./", $$versionLine, $$matches)) {exit;} $$majorVersion = $$matches[1]; $$agentsContents = preg_replace_callback("#(https://phpunit\.readthedocs\.io/en/)\d+\.0/writing-tests-for-phpunit\.html\#data-providers#", function($$m) use ($$majorVersion) { return $$m[1] . "$$majorVersion.0/writing-tests-for-phpunit.html#data-providers"; }, $$agentsContents); file_put_contents($$agentsFile, $$agentsContents);' || true)

migrations-docs-fix-readme-license-line-length-and-casing: #### Fix MIT license line length and disclaimer casing in README.md and etc/README.md.twig ##*I*##
	($(DOCKER_RUN) php -r 'foreach (["README.md", "etc/README.md.twig"] as $$readmeFile) { if (!file_exists($$readmeFile)) {continue;} $$readmeContents = file_get_contents($$readmeFile); if (!is_string($$readmeContents)) {continue;} $$readmeContents = str_replace(base64_decode("base64(readme-license-variant-a)"), base64_decode("base64(readme-license-baseline)"), $$readmeContents); file_put_contents($$readmeFile, $$readmeContents); }' || true)

migrations-docs-add-readme-license-vale-comments: #### Add Vale annotation comments to MIT license block in README.md and etc/README.md.twig ##*I*##
	($(DOCKER_RUN) php -r 'foreach (["README.md", "etc/README.md.twig"] as $$readmeFile) { if (!file_exists($$readmeFile)) {continue;} $$readmeContents = file_get_contents($$readmeFile); if (!is_string($$readmeContents)) {continue;} $$readmeContents = str_replace(base64_decode("base64(readme-license-baseline)"), base64_decode("base64(readme-license-vale-enhanced)"), $$readmeContents); file_put_contents($$readmeFile, $$readmeContents); }' || true)

migrations-docs-add-readme-license-curly-quotes-vale-comments: #### Add Vale CurlyQuotes annotation comments to MIT license block in README.md and etc/README.md.twig ##*I*##
	($(DOCKER_RUN) php -r 'foreach (["README.md", "etc/README.md.twig"] as $$readmeFile) { if (!file_exists($$readmeFile)) {continue;} $$readmeContents = file_get_contents($$readmeFile); if (!is_string($$readmeContents) || str_contains($$readmeContents, "proselint.CurlyQuotes")) {continue;} $$readmeContents = str_replace(base64_decode("base64(readme-license-vale-enhanced)"), base64_decode("base64(readme-license-vale-curly-quotes)"), $$readmeContents); file_put_contents($$readmeFile, $$readmeContents); }' || true)

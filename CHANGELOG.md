# Changelog

## [4.11.0](https://github.com/kantorge/yaffa/compare/v4.10.0...v4.11.0) (2026-12-27)


### ✨ Features

* filter the cash plan by verdict and show monthly top-ups and investments ([#655](https://github.com/kantorge/yaffa/issues/655)) ([10acb67](https://github.com/kantorge/yaffa/commit/10acb675e6e5cc3577224e9047ce35696257a730))
* show the investment name in the payee column ([#653](https://github.com/kantorge/yaffa/issues/653)) ([181fe6e](https://github.com/kantorge/yaffa/commit/181fe6e117366ff9c48b23be16d921a7b59d21e0))


### 🐛 Bug Fixes

* investment preselection from the investment view ([d7de408](https://github.com/kantorge/yaffa/commit/d7de40862a03e2e1fdbda0c37ba9e1e3eaf347a9))


### 🧪 Tests

* prune redundant tests and fix assertions that could not fail ([#654](https://github.com/kantorge/yaffa/issues/654)) ([1a50fa9](https://github.com/kantorge/yaffa/commit/1a50fa9fe8d2690cd5b0370a02d12acb9206fa41))

## [4.10.0](https://github.com/kantorge/yaffa/compare/v4.9.0...v4.10.0) (2026-12-26)


### 🛠️ Chores

* **deps-dev:** bump postcss-selector-parser from 7.1.7 to 7.2.1 ([#635](https://github.com/kantorge/yaffa/issues/635)) ([52c2cb7](https://github.com/kantorge/yaffa/commit/52c2cb73d3d9973dedd86f428adbfb557a239f92))
* **deps:** bump axios from 1.21.0 to 1.23.0 ([#637](https://github.com/kantorge/yaffa/issues/637)) ([77a2be6](https://github.com/kantorge/yaffa/commit/77a2be619e76534f32097589f80be48a1248483c))
* fix Vite config and dynamic import build warnings ([#646](https://github.com/kantorge/yaffa/issues/646)) ([4dcdf2b](https://github.com/kantorge/yaffa/commit/4dcdf2bb4e08298b796578dd3fd0f7280c9c36ee))
* replace MailHog with Mailpit in the development setup ([#648](https://github.com/kantorge/yaffa/issues/648)) ([a8ccfad](https://github.com/kantorge/yaffa/commit/a8ccfadb027d7a6ade2ad9c941bc1457bad9129d))


### ✨ Features

* add a validation card to the transaction form and reject over-allocated transactions ([#650](https://github.com/kantorge/yaffa/issues/650)) ([3bd8260](https://github.com/kantorge/yaffa/commit/3bd826097d7c1cd35a5853d53e134c4a9bfd55a1))
* add Spanish translation and a language dropdown ([#647](https://github.com/kantorge/yaffa/issues/647)) ([c0e61e8](https://github.com/kantorge/yaffa/commit/c0e61e8c4934d6bdfd8198baec968d803c326cbf))
* cash plan report with per-account band ([#642](https://github.com/kantorge/yaffa/issues/642)) ([c84b4a2](https://github.com/kantorge/yaffa/commit/c84b4a2f66ff7c5201653f668e28bcbe989de7a1))
* fetch currency rates for the whole demo history on sandbox reset ([#636](https://github.com/kantorge/yaffa/issues/636)) ([1151f37](https://github.com/kantorge/yaffa/commit/1151f375d3904b56ce4f90b49446cec014220287))
* harden and optimize Telescope for production use ([#645](https://github.com/kantorge/yaffa/issues/645)) ([85b2844](https://github.com/kantorge/yaffa/commit/85b2844c364c4983a9d3cab0af4e8724215412f5))
* new optional theme and several UI improvements ([#643](https://github.com/kantorge/yaffa/issues/643)) ([7ba3ee8](https://github.com/kantorge/yaffa/commit/7ba3ee82a5a5c9f503bf19e01c91dc8078f91e26))
* richer sandbox demo data, ending on the reset day ([#634](https://github.com/kantorge/yaffa/issues/634)) ([49dc2a5](https://github.com/kantorge/yaffa/commit/49dc2a59f7d5a338dd34ca95fb2cb934aa6a696d))
* scroll the transaction lists of the report tabs ([#651](https://github.com/kantorge/yaffa/issues/651)) ([a3fa4ec](https://github.com/kantorge/yaffa/commit/a3fa4ec58c837b392dfd21c28102c94e759b0161))


### 🐛 Bug Fixes

* inject investment price command services in handle() ([#640](https://github.com/kantorge/yaffa/issues/640)) ([dad6edc](https://github.com/kantorge/yaffa/commit/dad6edc9639053c5ec03f0bbe1b70fa7f8841675))
* left menu visibility ([4ee2b94](https://github.com/kantorge/yaffa/commit/4ee2b94adecf1b4da7e27e1480a25b741c4f16a9))
* limit date inputs to four-digit years ([#649](https://github.com/kantorge/yaffa/issues/649)) ([ac969cd](https://github.com/kantorge/yaffa/commit/ac969cd1ed96e4274b1e89c157c8e290976c2bc7))
* link the account page's cash flow button to the account entity ([541a0a8](https://github.com/kantorge/yaffa/commit/541a0a848caf740ec22f37e9bc5ea1c563fda09f))
* payee widget UI ([7e0b340](https://github.com/kantorge/yaffa/commit/7e0b340bb69141dce0cdc369079f73b52e9c8f46))
* set the JSON date format through Laravel's Date facade ([#641](https://github.com/kantorge/yaffa/issues/641)) ([d85fc81](https://github.com/kantorge/yaffa/commit/d85fc8110b025db0798789792c11f31b4d35d096))
* take the ignored row of unique rules from the route, not the input ([#639](https://github.com/kantorge/yaffa/issues/639)) ([00601f0](https://github.com/kantorge/yaffa/commit/00601f03129de80d973f0bd2ddfd2feb70bd737a))
* transaction table colors ([676c4a8](https://github.com/kantorge/yaffa/commit/676c4a891caf3952db7c6091c8a4b845ef1cb57a))
* vulnerable Composer packages ([cf2f3b3](https://github.com/kantorge/yaffa/commit/cf2f3b34031abcffb24e74af8eb49bb33545646c))


### 🚀 Performance Improvements

* shrink the Docker image with a slim Debian runtime stage ([#644](https://github.com/kantorge/yaffa/issues/644)) ([f481ccb](https://github.com/kantorge/yaffa/commit/f481ccb26ee3fab814d14017d3c9709cb3ba51a2))


### 🧪 Tests

* let browser waits run longer than the global browser timeout ([#638](https://github.com/kantorge/yaffa/issues/638)) ([fac82f4](https://github.com/kantorge/yaffa/commit/fac82f4ed8b92d658b7626ac69e3fd6e7a90382e))

## [4.9.0](https://github.com/kantorge/yaffa/compare/v4.8.0...v4.9.0) (2026-12-21)


### 🛠️ Chores

* **deps-dev:** bump vite from 8.3.6 to 8.4.4 ([#626](https://github.com/kantorge/yaffa/issues/626)) ([96f2b4b](https://github.com/kantorge/yaffa/commit/96f2b4ba4999364dc471a08af1b6742915a4be5c))


### 📚 Documentation

* add dashboard customization specification ([ac91f99](https://github.com/kantorge/yaffa/commit/ac91f999eeb85e2eb3a62d0b1b8efbf2f567b6a8))
* update dashboard docs and add test coverage map ([79ae738](https://github.com/kantorge/yaffa/commit/79ae738b57f624e5a4f8d83527a16d5dd60cfead))


### ✨ Features

* add portfolio, free cash and this month dashboard widgets ([#631](https://github.com/kantorge/yaffa/issues/631)) ([d3c1f34](https://github.com/kantorge/yaffa/commit/d3c1f344ff7a18d7c1f5e55ec7bac408f60d1ec5))
* clearer category form and consistent checkbox rows ([#630](https://github.com/kantorge/yaffa/issues/630)) ([c2a0a9c](https://github.com/kantorge/yaffa/commit/c2a0a9cc023810c9f5f71a5a47715ee1da531571))
* let users customize the dashboard ([#629](https://github.com/kantorge/yaffa/issues/629)) ([9b27506](https://github.com/kantorge/yaffa/commit/9b275069f134593ae10a023e2111144b566a973d))
* make AI document and Drive import emails actionable and private ([#627](https://github.com/kantorge/yaffa/issues/627)) ([ddfe73f](https://github.com/kantorge/yaffa/commit/ddfe73f91fd608e9254d0d7c5e885b3082671201))
* open AI documents and shared search on the account page ([#624](https://github.com/kantorge/yaffa/issues/624)) ([e515d93](https://github.com/kantorge/yaffa/commit/e515d93ee0510f397d33234edeb9622073776b0b))
* OpenAI-compatible AI provider with custom base URL ([#613](https://github.com/kantorge/yaffa/issues/613)) ([18d873f](https://github.com/kantorge/yaffa/commit/18d873f30050c9930a96e1450519ab319ef150c4))
* unify dashboard widgets in a shared WidgetCard ([e9e7689](https://github.com/kantorge/yaffa/commit/e9e768926ce0d1b1ca2fcfa5cae493aa4e8f2303))
* unify dashboard widgets in a shared WidgetCard ([#628](https://github.com/kantorge/yaffa/issues/628)) ([faaa6a0](https://github.com/kantorge/yaffa/commit/faaa6a074f80522f2f775d6295c674885c052784))


### 🐛 Bug Fixes

* block schedule calendar actions while the list reloads ([160e29a](https://github.com/kantorge/yaffa/commit/160e29a31ac8092979ee43bfd92f7b6483f2dcd8))
* change the base currency with a POST request ([#632](https://github.com/kantorge/yaffa/issues/632)) ([1f9a836](https://github.com/kantorge/yaffa/commit/1f9a8367dce5a18a6498719c6c4bd0022a49e0d7))
* ignore outdated responses when schedule calendar reloads overlap ([690538f](https://github.com/kantorge/yaffa/commit/690538fc426894e0fb9c845ddbab69d5e15e6986))
* update Composer packages and related vulnerabilities ([42712e7](https://github.com/kantorge/yaffa/commit/42712e79f8b7b8bb8456a3e406bcbb2a3b75a30a))
* update vulnerable Composer packages ([5351381](https://github.com/kantorge/yaffa/commit/5351381a2e927ff34ea0b04d8490053e0ffa3f83))


### 🚀 Performance Improvements

* faster page loads (module preloads, lazy charts, cached translations) ([#623](https://github.com/kantorge/yaffa/issues/623)) ([3a9e084](https://github.com/kantorge/yaffa/commit/3a9e084fb8bdbf8dc912d015654b0737b4dcb773))

## [4.8.0](https://github.com/kantorge/yaffa/compare/v4.7.1...v4.8.0) (2026-12-06)


### 🛠️ Chores

* **deps:** bump the npm_and_yarn group across 1 directory with 3 updates ([#618](https://github.com/kantorge/yaffa/issues/618)) ([b750464](https://github.com/kantorge/yaffa/commit/b75046451630217e16767f012368c562ba0d9523))


### ✨ Features

* historical inflation rates and inflation-adjusted reports ([#617](https://github.com/kantorge/yaffa/issues/617)) ([069dc93](https://github.com/kantorge/yaffa/commit/069dc9370c5c3cda7af89287ff0e2f5765f64b32))


### 🐛 Bug Fixes

* API token expiry lasts through the chosen day; compact token table ([#619](https://github.com/kantorge/yaffa/issues/619)) ([c94edf2](https://github.com/kantorge/yaffa/commit/c94edf2433564f2269bc7c0e458f385a4b7c3137))
* keep calendar dates in JSON when the app timezone is ahead of UTC ([#616](https://github.com/kantorge/yaffa/issues/616)) ([ad3c9ae](https://github.com/kantorge/yaffa/commit/ad3c9aef87e9d7beeac19a264635481e16aea99e))
* read category and account filters from validated input only ([#621](https://github.com/kantorge/yaffa/issues/621)) ([bd493c3](https://github.com/kantorge/yaffa/commit/bd493c3ca0698d6375a7ae16703bbd069aaa725d))


### 🔨 Code Refactoring

* unify form help text across the app ([#620](https://github.com/kantorge/yaffa/issues/620)) ([a4a31db](https://github.com/kantorge/yaffa/commit/a4a31db93e0423401192c0c4431e5e6d59105b9a))

## [4.7.1](https://github.com/kantorge/yaffa/compare/v4.7.0...v4.7.1) (2026-11-29)


### 🐛 Bug Fixes

* Composer update covering vulnerable package versions ([70aba21](https://github.com/kantorge/yaffa/commit/70aba21e53e7111b8976ec4dba7079cdeb5ea584))
* list all active accounts as import target ([#614](https://github.com/kantorge/yaffa/issues/614)) ([27b187f](https://github.com/kantorge/yaffa/commit/27b187f5c5c50132a0f3934fa4dc8317dca42064))
* NPM update covering vulnerable package versions ([959fbee](https://github.com/kantorge/yaffa/commit/959fbee2b2716c1c5f9b617819ea11dc68d214c8))

## [4.7.0](https://github.com/kantorge/yaffa/compare/v4.6.0...v4.7.0) (2026-11-22)


### 🛠️ Chores

* remove date helper function duplication ([5dc6256](https://github.com/kantorge/yaffa/commit/5dc6256708ac65da0b30ae02b976870ad3e7ea9f))


### 🎡 Continuous Integration

* fix the unit/feature MySQL step on ubuntu-26.04 and a flaky payee browser test ([#611](https://github.com/kantorge/yaffa/issues/611)) ([a1e3343](https://github.com/kantorge/yaffa/commit/a1e33433f14aa97ebdaae053e593ef69a719854d))


### 📚 Documentation

* mysql upgrade note ([8211eee](https://github.com/kantorge/yaffa/commit/8211eee54f2747416915ec234d59e93d8c7bf714))


### ✨ Features

* add budget drift suggestions feature ([#610](https://github.com/kantorge/yaffa/issues/610)) ([1c54285](https://github.com/kantorge/yaffa/commit/1c54285d9977b7d0077fe77b121f1601e35635eb))
* link to list of transactions from the budget report ([170a459](https://github.com/kantorge/yaffa/commit/170a459bf52109c6a4c8a2cb611d5500c457d573))


### 🐛 Bug Fixes

* security patches for infrastructure layers ([2a6d2cf](https://github.com/kantorge/yaffa/commit/2a6d2cf30d8b7069d9416b61ae698eb0e340fe01))
* simplify the account action list ([37f1d7a](https://github.com/kantorge/yaffa/commit/37f1d7a83d9f3b0456a410a42837cc2fbdbca77c))
* transaction form callback action availability ([cae0212](https://github.com/kantorge/yaffa/commit/cae02123851b5d500f3ea8f0e48d4012ed5c8f43))
* transaction form mobile layout and behavior ([e393666](https://github.com/kantorge/yaffa/commit/e3936669c7906550024f56e61aca80cf0d834da8))


### 🔨 Code Refactoring

* simplify date formatters ([#603](https://github.com/kantorge/yaffa/issues/603)) ([1766546](https://github.com/kantorge/yaffa/commit/17665466c432c201c82653a6389c5388ebe4a7b9))

## [4.6.0](https://github.com/kantorge/yaffa/compare/v4.5.1...v4.6.0) (2026-11-07)


### 🛠️ Chores

* upgrade node version ([78bf56e](https://github.com/kantorge/yaffa/commit/78bf56eef20d4448dc1f7dab1e7032f3538f3be4))


### ✨ Features

* improve transaction form selector behavior ([#599](https://github.com/kantorge/yaffa/issues/599)) ([1c4b42b](https://github.com/kantorge/yaffa/commit/1c4b42bf97ab84e984487bc6aa20f5d1adc45dd7))
* investment and account improvements (account filter, account holdings card, responsive layout) ([#600](https://github.com/kantorge/yaffa/issues/600)) ([cb87c75](https://github.com/kantorge/yaffa/commit/cb87c75b5db5d2e2e75480d3afe6b5895a7694c7))


### 🐛 Bug Fixes

* minor lint error ([a1f5f7b](https://github.com/kantorge/yaffa/commit/a1f5f7bc105fff8969b8c56780ba1fb3d84ba7a7))
* stale docs ([bb9cb4f](https://github.com/kantorge/yaffa/commit/bb9cb4f82af11adaf58858d9c3e014b5fc6c1d25))

## [4.5.1](https://github.com/kantorge/yaffa/compare/v4.5.0...v4.5.1) (2026-11-06)


### 🛠️ Chores

* Composer update ([#596](https://github.com/kantorge/yaffa/issues/596)) ([0e332c0](https://github.com/kantorge/yaffa/commit/0e332c0e37d1f77799c957947c4f6e7befef92c6))
* npm update ([#597](https://github.com/kantorge/yaffa/issues/597)) ([dc13db2](https://github.com/kantorge/yaffa/commit/dc13db22dd9b3ce2d1cc6df8119e91215080367c))


### 🐛 Bug Fixes

* close all notifications waiting for an arriving itemized document ([#595](https://github.com/kantorge/yaffa/issues/595)) ([451d852](https://github.com/kantorge/yaffa/commit/451d852ee28865e20ea98d2fae82ccfaf17f310b))
* unify styling and wording of missing values ([#594](https://github.com/kantorge/yaffa/issues/594)) ([0856824](https://github.com/kantorge/yaffa/commit/08568249efefa6270bd1c9cf418db23e717a00d4))
* waterfall chart label ([7e27474](https://github.com/kantorge/yaffa/commit/7e2747495a9e69a00f00e0e5cc058aca66c1ec91))

## [4.5.0](https://github.com/kantorge/yaffa/compare/v4.4.0...v4.5.0) (2026-11-03)


### 🛠️ Chores

* gemini ai model deprecations ([c604a82](https://github.com/kantorge/yaffa/commit/c604a822b771d2775894a07fe11eb7b97c566d35))
* gemini ai model deprecations ([feba81b](https://github.com/kantorge/yaffa/commit/feba81b3c15cb2bdbd717ad49d659c094240b0ca))


### ✨ Features

* category waterfall group toggles with investment buy/sell bars ([#588](https://github.com/kantorge/yaffa/issues/588)) ([26c68e7](https://github.com/kantorge/yaffa/commit/26c68e7bc1cb9cff8a7b76acc9cda4627ace1cff))


### 🐛 Bug Fixes

* add missing currency label to monthly breakdown report ([4e84cb9](https://github.com/kantorge/yaffa/commit/4e84cb91c2bfc2b7ae3db2ff70c55511aa5333ca))
* monthly schedule month-end date handling ([#591](https://github.com/kantorge/yaffa/issues/591)) ([40ad6ec](https://github.com/kantorge/yaffa/commit/40ad6ec37434f5be5e3adb5bd7fb16038fb77b26))
* row coloring for skipped transaction instances ([1f26245](https://github.com/kantorge/yaffa/commit/1f2624532a1113ec2cfb7955550d12f21405b20b))
* schedule pattern summary ([#592](https://github.com/kantorge/yaffa/issues/592)) ([50fc1f6](https://github.com/kantorge/yaffa/commit/50fc1f6c467f5263eb3e833f326d8ae3d2bf17fe))

## [4.4.0](https://github.com/kantorge/yaffa/compare/v4.3.0...v4.4.0) (2026-10-31)


### 🛠️ Chores

* add the Edit action to the account page ([e6a4d08](https://github.com/kantorge/yaffa/commit/e6a4d0867e8b24c7ab0b3b735aa8182f6a83d883))
* **deps:** bump follow-redirects ([#585](https://github.com/kantorge/yaffa/issues/585)) ([d93f7ef](https://github.com/kantorge/yaffa/commit/d93f7ef3d4f959f3832645477500f54413612ed1))


### ✨ Features

* add return to AI document list callback when finalizing ([45f818c](https://github.com/kantorge/yaffa/commit/45f818ced0dbee7d70f0b6ccd7c077d74650acbf))


### 🐛 Bug Fixes

* AI document details display ([caaa35a](https://github.com/kantorge/yaffa/commit/caaa35af482359ca893b858b9af5bccbe5777956))
* AI document table display ([ecb548d](https://github.com/kantorge/yaffa/commit/ecb548d71f4d4b9d30c4e1f616c4966b0105257c))
* transaction form initial amount display ([4f236df](https://github.com/kantorge/yaffa/commit/4f236dfcae9d0c345aa5c7684c83402a04f46bac))

## [4.3.0](https://github.com/kantorge/yaffa/compare/v4.2.0...v4.3.0) (2026-10-31)


### 📚 Documentation

* fixed missing note in UPGRADE.md ([0555124](https://github.com/kantorge/yaffa/commit/0555124664ba625589fb2badeb43b37d96750002))


### ✨ Features

* introduce comprehensive mobile app API support ([#581](https://github.com/kantorge/yaffa/issues/581)) ([9a25c67](https://github.com/kantorge/yaffa/commit/9a25c676b5006a278a9994d83f8428f5462e02e3))
* several small UI improvements ([#583](https://github.com/kantorge/yaffa/issues/583)) ([adfd120](https://github.com/kantorge/yaffa/commit/adfd120403ab53d29babc5c2c41a24bfd41f4bd5))


### 🐛 Bug Fixes

* deployer script permission issues ([3c470be](https://github.com/kantorge/yaffa/commit/3c470be550194cf63f8f1f31590344d1605767ec))
* more fluent notification about transaction type changes ([cbc8308](https://github.com/kantorge/yaffa/commit/cbc8308e0cdf316ab44a18d2e880d117ecfe5a7e))
* transaction type change confirm in standard modal ([#582](https://github.com/kantorge/yaffa/issues/582)) ([f2f4d29](https://github.com/kantorge/yaffa/commit/f2f4d2964dddae065b79d63eeb42b789908a8a20))

## [4.2.0](https://github.com/kantorge/yaffa/compare/v4.1.0...v4.2.0) (2026-10-25)


### 🛠️ Chores

* **deps:** bump the npm_and_yarn group across 1 directory with 3 updates ([#567](https://github.com/kantorge/yaffa/issues/567)) ([f75be48](https://github.com/kantorge/yaffa/commit/f75be4832f93e78ca11914b6e6d3da23c5dd2e2a))
* **deps:** bump the npm_and_yarn group across 1 directory with 4 updates ([#574](https://github.com/kantorge/yaffa/issues/574)) ([2d86255](https://github.com/kantorge/yaffa/commit/2d862551a2c07e4ad21a525035bdac68d5e57a9a))
* remove unused dusk attributes ([#573](https://github.com/kantorge/yaffa/issues/573)) ([da2a922](https://github.com/kantorge/yaffa/commit/da2a922969fb3a72e69649c25532b4ae9e5adf10))
* **i18n:** replace the 'standard transaction' UI wording ([#579](https://github.com/kantorge/yaffa/issues/579)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))


### 🎡 Continuous Integration

* add translation sync check for pull requests ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))


### 📚 Documentation

* cleanup technical details from UPGRADE.md ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))


### ✨ Features

* add delete button to transaction display page ([f36f6a9](https://github.com/kantorge/yaffa/commit/f36f6a931b7cdc9cec8d615dfd70333f98f0d2af))
* AI-based transaction creation from qualifying payees and documents ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* improvement to Investment Index Render ([#559](https://github.com/kantorge/yaffa/issues/559)) ([90124f5](https://github.com/kantorge/yaffa/commit/90124f5d00110adc1a8061aca1834e8cef820323))
* introduce transaction templates ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* enhance AI document lifecycle and duplicate detection ([#564](https://github.com/kantorge/yaffa/issues/564)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* introduce payee profiles and matching groundwork ([#566](https://github.com/kantorge/yaffa/issues/566)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* unify payee/account matching for drafts and auto-record gates ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* polish the AI documents table ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* show loader in AI document duplicates card and recheck after entry ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* show linked transaction tab and mark-as-checked action on AI document view ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* skip matching schedule occurrence when AI document is auto-recorded ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))
* auto-dismiss non-financial AI documents and show the dismissal reason ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))


### 🐛 Bug Fixes

* **i18n:** DataTables text follows language setting, not locale ([#578](https://github.com/kantorge/yaffa/issues/578)) ([622de7f](https://github.com/kantorge/yaffa/commit/622de7f2437cd2faf810ce43c6aa6a9e23d5aae0)), closes [#576](https://github.com/kantorge/yaffa/issues/576)
* opening balance decimal handling ([#577](https://github.com/kantorge/yaffa/issues/577)) ([78dbe95](https://github.com/kantorge/yaffa/commit/78dbe95a2087c719b28e3b68e386f02400e043c0))
* pint cleanup ([151b70e](https://github.com/kantorge/yaffa/commit/151b70e16527c29ec9f37be87b54ed81f579bd96))
* sandbox settings ([5c82357](https://github.com/kantorge/yaffa/commit/5c82357e444dc9a691a570c388565e71526ff0ea))


### 🚀 Performance Improvements

* slim down and batch the AI document list API ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))


### 🧪 Tests

* fix and simplify various tests ([#572](https://github.com/kantorge/yaffa/issues/572)) ([18a8cc1](https://github.com/kantorge/yaffa/commit/18a8cc1d06355e9a25b9cbd63d693f3953b16c2e))

## [4.1.0](https://github.com/kantorge/yaffa/compare/v4.0.0...v4.1.0) (2026-10-17)


### 🛠️ Chores

* composer update ([fbaeb6b](https://github.com/kantorge/yaffa/commit/fbaeb6bcf6bee909b89dd784d4093305173ef382))
* deprecate retired OpenAI models (gpt-4o, gpt-4o-mini) ([#569](https://github.com/kantorge/yaffa/issues/569)) ([67dc30e](https://github.com/kantorge/yaffa/commit/67dc30ec5cbce357a0df7ab4520a8f033e183770))
* **deps:** remove sentry/sentry-laravel ([5531023](https://github.com/kantorge/yaffa/commit/55310231db282d620ec41deff5c5fd4b1aa167ae))
* npm install ([2f33224](https://github.com/kantorge/yaffa/commit/2f33224a953f697db6d1fce2634e95e4075c5c8f))
* Security upgrade axios from 1.18.1 to 1.20.0 ([2984f03](https://github.com/kantorge/yaffa/commit/2984f03eecdfc1b708e1c077fba2ed729ce8ef2f))
* **ui:** replace Select2 with Tom Select and add Pest 5 browser tests ([#554](https://github.com/kantorge/yaffa/issues/554)) ([9164bfc](https://github.com/kantorge/yaffa/commit/9164bfc5ee119c78dfa289d95b00fa6b972156b7))


### ✨ Features

* payee and category show pages ([#558](https://github.com/kantorge/yaffa/issues/558)) ([a53b3c1](https://github.com/kantorge/yaffa/commit/a53b3c1a01e9d9cb5cfae01189ad655a6fe453cc))


### 🐛 Bug Fixes

* add warning if import returned no drafts ([c8323bf](https://github.com/kantorge/yaffa/commit/c8323bf65be1d55e330d68c45e90aa11c6e3dcd0))
* AI document duplicate detection ([a1cf208](https://github.com/kantorge/yaffa/commit/a1cf2084e1d26b74316c222f1f37a96b27bdc8e7))
* broken layout for related AI documents ([5a9a4b8](https://github.com/kantorge/yaffa/commit/5a9a4b85b8e625315128618347f9b3606b4c6c12))
* monthly breakdown report layout ([f43b015](https://github.com/kantorge/yaffa/commit/f43b0153230334da61303411369fba083258f89a))
* package.json to reduce vulnerabilities ([fbba180](https://github.com/kantorge/yaffa/commit/fbba1805e020a85ce4d63a46b8cd8a51f79a003e))
* payee category preference validation rule ([5b29203](https://github.com/kantorge/yaffa/commit/5b292031b1f861c128fa45e9d1b983e69eb80bc5))


### 🔨 Code Refactoring

* move preferred import profile from account_entities to accounts ([#565](https://github.com/kantorge/yaffa/issues/565)) ([54564d2](https://github.com/kantorge/yaffa/commit/54564d2a3ef57fb7728b7064d1a180510a366e6a))
* Vue components for robust data flow ([#557](https://github.com/kantorge/yaffa/issues/557)) ([d89b27a](https://github.com/kantorge/yaffa/commit/d89b27a07e965fa665496d3765a07e153f968dfd))

## [4.0.0](https://github.com/kantorge/yaffa/compare/v3.6.2...v4.0.0) (2026-09-26)

<<<<<<< Updated upstream

### 🛠️ Chores

* composer update ([3f6526a](https://github.com/kantorge/yaffa/commit/3f6526a3c4f850c5a4da43421518484efecbe7c1))
* deployment and versioning improvements ([da9a2cc](https://github.com/kantorge/yaffa/commit/da9a2cca7a3ee4401930961692f98d1c266424b0))
* ESLint cleanup and 2-space JS/Vue formatting ([#551](https://github.com/kantorge/yaffa/issues/551)) ([496de2b](https://github.com/kantorge/yaffa/commit/496de2bf060eda1e9942630d11347d06a6a46ccc))
* release 4.0.0 ([0102b05](https://github.com/kantorge/yaffa/commit/0102b05a9f31dd2dd0aae5ded98189e8f1fe8704))


### 📚 Documentation

* fix outdated docs ([11e925e](https://github.com/kantorge/yaffa/commit/11e925e36497f7d8b9d328ad070a3c796709d9ce))
* fixes and clarifications for the upgrade guide ([e8f44e0](https://github.com/kantorge/yaffa/commit/e8f44e061df7e937e4a926d073361bd7027498f8))
=======
Major release: standalone budgets, a new recurrence engine, exact decimal arithmetic, API tokens with two-factor authentication, and Laravel 13.

**Before upgrading, read the [3.x to 4.x upgrade guide](https://github.com/kantorge/yaffa/blob/main/UPGRADE.md#upgrade-from-yaffa-3x-to-4x).** Update to the latest 3.x release first, run `php artisan app:check:budget-migration`, and back up your database. The data migrations cannot be undone with `migrate:rollback`.


### ⚠ BREAKING CHANGES

* **budgets:** the `transactions.budget` flag is removed and replaced by a standalone `Budget` entity. Budget-only transactions are converted to `Budget` rows (one per category) and deleted from `transactions`. The "Budget" checkbox on the transaction form is removed; budgets are managed from Reports → Schedules and Budgets ([#525](https://github.com/kantorge/yaffa/issues/525), [#528](https://github.com/kantorge/yaffa/issues/528))
* **schedules:** schedule and budget recurrence is stored in a single RFC 5545 `rrule` column, and the `frequency`/`interval`/`count`/`end_date` columns are dropped. The recurrence fields in the UI and API are unchanged ([#548](https://github.com/kantorge/yaffa/issues/548))
* **api:** money and quantity fields in `/api/v1/*` responses are decimal strings instead of JSON numbers. Report endpoints are unaffected ([#522](https://github.com/kantorge/yaffa/issues/522))
* **api:** `GET /api/v1/transactions/scheduled-items` no longer accepts `type=budget|budget_only|both|any`. The budget-vs-actual chart response adds `budgetBreakdown` and `scheduleBreakdown` arrays ([#525](https://github.com/kantorge/yaffa/issues/525))
* **auth:** reCAPTCHA is removed from login, registration and password reset. `RECAPTCHA_*` variables are no longer read ([8530275](https://github.com/kantorge/yaffa/commit/8530275e))
* **platform:** requires Laravel 13 and the `ext-bcmath` PHP extension. Laravel 13 changes the default `CACHE_PREFIX`, `REDIS_PREFIX` and `SESSION_COOKIE` values, so pin them in `.env` to keep existing cache and sessions ([8530275](https://github.com/kantorge/yaffa/commit/8530275e), [#522](https://github.com/kantorge/yaffa/issues/522))
* **docker:** the Caddy reverse proxy is now the `https` Compose profile instead of a commented-out block. Re-apply any manual Caddy edits and start it with `docker compose --profile https up -d` ([#531](https://github.com/kantorge/yaffa/issues/531))
* **ai documents:** deleting an AI document no longer deletes the transaction created from it ([#547](https://github.com/kantorge/yaffa/issues/547))
>>>>>>> Stashed changes


### ✨ Features

<<<<<<< Updated upstream
* add AI document cleanup and retention policy ([#547](https://github.com/kantorge/yaffa/issues/547)) ([e0ee75f](https://github.com/kantorge/yaffa/commit/e0ee75fdfffa6e1de8572ff3583616db3e4adb30))
* enhance recurrence with RRULE & month-end patterns ([#548](https://github.com/kantorge/yaffa/issues/548)) ([38b3915](https://github.com/kantorge/yaffa/commit/38b391505c2aa05519a24591c23fb8689abe8830))
=======
* **budgets:** standalone budgets with a combined Schedules and Budgets report, budget-vs-actual chart drill-down, inflation-adjusted forecasting and dashboard widgets ([#525](https://github.com/kantorge/yaffa/issues/525), [#528](https://github.com/kantorge/yaffa/issues/528))
* **schedules:** ordinal weekday patterns such as "first Wednesday of every month" or "last Friday of November" ([#518](https://github.com/kantorge/yaffa/issues/518))
* **schedules:** "N days before month end" and "last business day of month" patterns for schedules and budgets ([#548](https://github.com/kantorge/yaffa/issues/548))
* **schedules:** "skip to nearest future occurrence" when entering a scheduled transaction, step buttons and pattern validation for the next occurrence date, and a new dashboard calendar ([#518](https://github.com/kantorge/yaffa/issues/518))
* **security:** personal API access tokens with `read`/`write`/`settings` scopes, and optional TOTP two-factor authentication with recovery codes, both managed from user settings ([#512](https://github.com/kantorge/yaffa/issues/512))
* **precision:** exact decimal arithmetic for money and quantities, which removes rounding drift in split totals, investment values and monthly summaries ([#522](https://github.com/kantorge/yaffa/issues/522))
* **reports:** Find Transactions adds transaction type and investment filters, a category waterfall chart and item-level breakdown filtering. The dashboard waterfall widget now links into the report ([#520](https://github.com/kantorge/yaffa/issues/520))
* **ai documents:** opt-in, per-user retention policy that deletes old finalized documents, and sends reminder emails for old documents that are not finalized ([#547](https://github.com/kantorge/yaffa/issues/547))
* **accounts:** account history uses virtual scrolling for large histories, and tables across the app use a single contextual action menu per row ([#543](https://github.com/kantorge/yaffa/issues/543))
* **docker:** the container generates and keeps its `APP_KEY` on first boot, so `docker compose up -d` works without editing `.env` ([#527](https://github.com/kantorge/yaffa/issues/527))
* **docker:** HTTPS through Caddy as a Compose profile, with a configurable `APP_PORT` ([#531](https://github.com/kantorge/yaffa/issues/531))
>>>>>>> Stashed changes


### 🐛 Bug Fixes

<<<<<<< Updated upstream
* account opening balance form behavior ([050a49d](https://github.com/kantorge/yaffa/commit/050a49d4b4667b7dc24bbbe933fd0ced4a00539a))
* account view toggle button placement ([f4ac9f5](https://github.com/kantorge/yaffa/commit/f4ac9f5c66b9a819f808414460d7263945ee2f84))
* datatables footer layout ([72798fa](https://github.com/kantorge/yaffa/commit/72798fabfc7b1741742a699f97ba15e040c1c2e9))
* demo data transformation ([342653f](https://github.com/kantorge/yaffa/commit/342653f074600a812c66ebd815bcc204ddf5d5a6))
* drop leftover plain index after re-adding the unique key it replaces ([54364bc](https://github.com/kantorge/yaffa/commit/54364bcfd6336cec1392ba795431c689bcdeb372))
* html sanitizer cache usage ([e99e222](https://github.com/kantorge/yaffa/commit/e99e2223186fef92e7c234081dc9a6e39091deef))
* migration operations ([e4154c5](https://github.com/kantorge/yaffa/commit/e4154c532df4c356717e989239eef2df6deb4e60))
* render notification and toast text as plain text to prevent XSS ([#552](https://github.com/kantorge/yaffa/issues/552)) ([fbd17a3](https://github.com/kantorge/yaffa/commit/fbd17a3ce506aa21393490a2b99f9070d57af352))
* various fixes and improvements based on testing ([8ad5211](https://github.com/kantorge/yaffa/commit/8ad5211d7326a31b03b3faf198fd2bb3493f2409))
* various fixes and improvements based on testing ([c3d35da](https://github.com/kantorge/yaffa/commit/c3d35daeb90a54967fc84e43c1e21018704f4fdf))
* various fixes and improvements based on testing and review ([661d914](https://github.com/kantorge/yaffa/commit/661d914b28c43169ef9957def8a4ceb80740d1fa))
=======
* render notification and toast text as plain text to prevent XSS ([#552](https://github.com/kantorge/yaffa/issues/552))
* "first Wednesday" style schedules no longer fall back to a fixed day of the month ([#525](https://github.com/kantorge/yaffa/issues/525))
* over-precise money input is rejected instead of silently rounded, and amounts display with their stored precision ([#542](https://github.com/kantorge/yaffa/issues/542), [4753265](https://github.com/kantorge/yaffa/commit/47532656))
* forms in modals ask for confirmation before discarding unsaved input, and deleting currencies, tags, categories and groups works without a page reload ([#535](https://github.com/kantorge/yaffa/issues/535))
* investment price web scraping no longer depends on the unmaintained roach-php package ([#537](https://github.com/kantorge/yaffa/issues/537))
* AI documents created from pasted text stored an invalid file path. A migration repairs existing ones ([#547](https://github.com/kantorge/yaffa/issues/547))
* many smaller fixes to schedules, budgets, forms, tables and migrations found during 4.0 testing and review


### 🚀 Performance Improvements

* redundant indexes removed, and primary/unique keys added to pivot tables. Duplicate pivot rows are cleaned up during migration ([#526](https://github.com/kantorge/yaffa/issues/526))
* number and date formatters are cached, which speeds up large tables ([#543](https://github.com/kantorge/yaffa/issues/543))


### 🛠️ Chores

* upgrade to Laravel 13 and PHPUnit 13 ([8530275](https://github.com/kantorge/yaffa/commit/8530275e), [#538](https://github.com/kantorge/yaffa/issues/538), [#539](https://github.com/kantorge/yaffa/issues/539))
* ESLint cleanup and 2-space JS/Vue formatting ([#551](https://github.com/kantorge/yaffa/issues/551))
* Docker image versioning and deployment improvements ([2387ec1](https://github.com/kantorge/yaffa/commit/2387ec17), [da9a2cc](https://github.com/kantorge/yaffa/commit/da9a2cca))
>>>>>>> Stashed changes

## [3.6.2](https://github.com/kantorge/yaffa/compare/v3.6.1...v3.6.2) (2026-09-13)


### 🐛 Bug Fixes

* prevent duplicate scheduled transactions from overlapping executions ([#544](https://github.com/kantorge/yaffa/issues/544)) ([dbed841](https://github.com/kantorge/yaffa/commit/dbed841aa251bf0a8e84525dd55cd504b5cd9e19))

## [3.6.1](https://github.com/kantorge/yaffa/compare/v3.6.0...v3.6.1) (2026-08-21)


### 🐛 Bug Fixes

* V4 preparations ([068426f](https://github.com/kantorge/yaffa/commit/068426fb91bb2596a0f774bb4eb47a6dc2014498))

## [3.6.0](https://github.com/kantorge/yaffa/compare/v3.5.2...v3.6.0) (2026-08-20)


### 🛠️ Chores

* composer update ([3599e75](https://github.com/kantorge/yaffa/commit/3599e75370794db7feee343e7b5ea0d70471c8fb))
* **deps:** bump the npm_and_yarn group across 1 directory with 2 updates ([#521](https://github.com/kantorge/yaffa/issues/521)) ([49ba55c](https://github.com/kantorge/yaffa/commit/49ba55c65006de8df20860e5e97f6286952208da))


### ✨ Features

* add new AI models and providers ([71ad418](https://github.com/kantorge/yaffa/commit/71ad4187617416ac81aa9ef1e9d6ae8363dbf2a8))


### 🐛 Bug Fixes

* npm vulnerabilities ([a99866a](https://github.com/kantorge/yaffa/commit/a99866a09cb68a8e33f75c405c9e8f4c503fa0c1))
* remove unsupported menu toggler ([2dcee81](https://github.com/kantorge/yaffa/commit/2dcee8166a99bcc885a6078481e8b8e3bb2194d3))
* standardizes frontend date handling ([#517](https://github.com/kantorge/yaffa/issues/517)) ([e8f4066](https://github.com/kantorge/yaffa/commit/e8f4066d396c07e8237671ff359e84cb44748c8c))
* widen pre-migration budget check to match transforming migration ([#532](https://github.com/kantorge/yaffa/issues/532)) ([72901cd](https://github.com/kantorge/yaffa/commit/72901cdc3816ca27eac4c234f3e5aff9933a7be0))

## [3.5.2](https://github.com/kantorge/yaffa/compare/v3.5.1...v3.5.2) (2026-07-26)


### 🛠️ Chores

* demo database backend support ([#506](https://github.com/kantorge/yaffa/issues/506)) ([7a61cb7](https://github.com/kantorge/yaffa/commit/7a61cb7520167ae99f001781bb6042fddce500a5))
* **deps:** bump axios in the npm_and_yarn group across 1 directory ([#508](https://github.com/kantorge/yaffa/issues/508)) ([1b56b4d](https://github.com/kantorge/yaffa/commit/1b56b4dea8cfea762711941dbba44db9d1a84f10))
* local development settings ([2989254](https://github.com/kantorge/yaffa/commit/2989254ab509a5b3d61393d7752254ebad93a65b), [6d5b96d](https://github.com/kantorge/yaffa/commit/6d5b96db633147613b8c427f4333434c11d9f5e9))
* minor tweak to AI prompt ([34471b3](https://github.com/kantorge/yaffa/commit/34471b36bb6a189c785da4adbfa95d63e0bc1c20))
* preparation for upcoming major version ([7803fb9](https://github.com/kantorge/yaffa/commit/7803fb92f687aa2db8e70d258bbd38f083ac7d5c))


### 📚 Documentation

* start planning redesigned and extended budgeting and forecasting features ([0be28bb](https://github.com/kantorge/yaffa/commit/0be28bb12ba0aea52410522f8ec4896ac6044aa9), [69ecf00](https://github.com/kantorge/yaffa/commit/69ecf00ec3de1d41b4f326c74825ca913972bf7c), [5977fb3](https://github.com/kantorge/yaffa/commit/5977fb3c84d7f1ba0877074193604e6fadc22e3b), [cc27585](https://github.com/kantorge/yaffa/commit/cc27585d61ec8e018e156815e00ae03e0a811327))


### 🐛 Bug Fixes

* investment schedule instances and forecast row actions ([6945047](https://github.com/kantorge/yaffa/commit/694504762754c95f49a9ef7fbcc4e651cd313e57))
* package updates ([#511](https://github.com/kantorge/yaffa/issues/511)) ([1a976d7](https://github.com/kantorge/yaffa/commit/1a976d766aa58393f4376f064e7009b532d05f2d))


### 🚀 Performance Improvements

* optimizes monthly account balance forecasts ([#515](https://github.com/kantorge/yaffa/issues/515)) ([06eddce](https://github.com/kantorge/yaffa/commit/06eddce7b56a06a87c2c2a8763e0da9122301d3f))

## [3.5.1](https://github.com/kantorge/yaffa/compare/v3.5.0...v3.5.1) (2026-07-10)


### 🐛 Bug Fixes

* cashflow forecast calculation ([5ce37f5](https://github.com/kantorge/yaffa/commit/5ce37f56d93e99c73fe7c015dbc1bbc0e6b0375b))
* sandbox data date adjustment ([bab8014](https://github.com/kantorge/yaffa/commit/bab8014f630d25c747c0e469a28113ec9ea09d25))
* sandbox data date adjustment ([b815395](https://github.com/kantorge/yaffa/commit/b815395c534ee99ce4e0631e45cd097edb4faa83))
* sandbox data enrichment ([09d40b9](https://github.com/kantorge/yaffa/commit/09d40b970f7308d6b009234aca49aea4a5e344fe))

## [3.5.0](https://github.com/kantorge/yaffa/compare/v3.4.1...v3.5.0) (2026-07-09)


### 📚 Documentation

* small tweaks to the readme ([bf512e8](https://github.com/kantorge/yaffa/commit/bf512e8fb71f92e4571449632064cfd7c1f68e6a))


### ✨ Features

* introduces CSV/QIF file import with custom profiles and enhanced review ([#497](https://github.com/kantorge/yaffa/issues/497)) ([11291d0](https://github.com/kantorge/yaffa/commit/11291d065ea791df00f53340c262b9a2b8fab3bd))


### 🐛 Bug Fixes

* minor translation changes ([5e583b8](https://github.com/kantorge/yaffa/commit/5e583b80f816af68a2e055ee6600a1ed6ce32d67))

## [3.4.1](https://github.com/kantorge/yaffa/compare/v3.4.0...v3.4.1) (2026-07-06)

### 🐛 Bug Fixes

* Ensures consistent date and timezone handling ([d5345be](https://github.com/kantorge/yaffa/commit/d5345beb41f2fad4f7602044f6700aac3972c2a6))

### 🛠️ Chores

* **deps:** bump form-data in the npm_and_yarn group across 1 directory ([#498](https://github.com/kantorge/yaffa/issues/498)) ([453e665](https://github.com/kantorge/yaffa/commit/453e66573347449e44807ccf192fc5154a4fc89b))
* reduce sandbox footprint ([a184179](https://github.com/kantorge/yaffa/commit/a184179740047d39010cbf42301193393f4302c3))
* security fixes ([1ae8387](https://github.com/kantorge/yaffa/commit/1ae83879821bf8f8c740e4fea795f9e57f98ef66))

## [3.4.0](https://github.com/kantorge/yaffa/compare/v3.3.0...v3.4.0) (2026-06-17)


### 🛠️ Chores

* **deps:** bump esbuild in the npm_and_yarn group across 1 directory ([#491](https://github.com/kantorge/yaffa/issues/491)) ([dd83518](https://github.com/kantorge/yaffa/commit/dd83518e1e38b429bf50a24baf4f101822c05660))


### 📚 Documentation

* add Claude-specific guidelines and update other AI-related docs ([22d30ba](https://github.com/kantorge/yaffa/commit/22d30baf7b8569b6a9bb445b13ee9020544210e5))


### ✨ Features

* support configurable decimal separators for web-scraped investment prices ([#493](https://github.com/kantorge/yaffa/issues/493)) ([9fed197](https://github.com/kantorge/yaffa/commit/9fed197a5512c711ea32fa05590234fb8f946dbd))
* UI improvements and introducing dark mode ([4e06cc6](https://github.com/kantorge/yaffa/commit/4e06cc60cd05da53caaf02fb05fb9b0f2eeca272))


## [3.3.0](https://github.com/kantorge/yaffa/compare/v3.2.0...v3.3.0) (2026-06-09)


### 🛠️ Chores

* NPM package updates ([a4f2970](https://github.com/kantorge/yaffa/commit/a4f297054b0c05832d63816e6890ed07f2024e05))
* update Composer dependencies ([0084089](https://github.com/kantorge/yaffa/commit/00840899e4223f86c37f5eae76c54ef412dd28db))


### ✨ Features

* adds generic API investment price provider ([#487](https://github.com/kantorge/yaffa/issues/487)) ([39a2e46](https://github.com/kantorge/yaffa/commit/39a2e46f20cc935174c42ea1b457fde425330ab8))
* adopts official MySQL Docker image ([#488](https://github.com/kantorge/yaffa/issues/488)) ([b313597](https://github.com/kantorge/yaffa/commit/b313597f3a26b38bd68c5edb7c7f63cafe06b3c8))
* enhances UI with panel toggles and state persistence ([#486](https://github.com/kantorge/yaffa/issues/486)) ([f00a4c3](https://github.com/kantorge/yaffa/commit/f00a4c36482727d339236ded80444b0df9d78b1a))

## [3.2.0](https://github.com/kantorge/yaffa/compare/v3.1.1...v3.2.0) (2026-05-31)


### 🛠️ Chores

* Composer update ([78217c1](https://github.com/kantorge/yaffa/commit/78217c1c0cec1d71e11e1eac81947694b05911c6))


### ✨ Features

* adds AI Category Learning Management and Document Tools ([#482](https://github.com/kantorge/yaffa/issues/482)) ([045b501](https://github.com/kantorge/yaffa/commit/045b50116921792ec2ba5814840d708667b3449b))

## [3.1.1](https://github.com/kantorge/yaffa/compare/v3.1.0...v3.1.1) (2026-05-24)


### 🛠️ Chores

* Adds interactive Artisan browser ([881362a](https://github.com/kantorge/yaffa/commit/881362a41736f7c59e034f81daa2d6395007e8bf))
* convert scheduled commands to class references ([#480](https://github.com/kantorge/yaffa/issues/480)) ([fe5a1fa](https://github.com/kantorge/yaffa/commit/fe5a1fae4ac9997faa38a15cd33da69a99cba9f1))
* remove outdated Artisan command ([ab7526b](https://github.com/kantorge/yaffa/commit/ab7526b84a688b0fb881f2d184cf08c3b86998a9))
* update Composer packages ([f4466a7](https://github.com/kantorge/yaffa/commit/f4466a75dddaf9305f1f59e90ee51479cc6122cb))


### 🐛 Bug Fixes

* add loader to AI documents datatable ([b3db6a4](https://github.com/kantorge/yaffa/commit/b3db6a4cc6e8daed39cb07c2880296303049828f))
* Docker smoke test action ([88630d3](https://github.com/kantorge/yaffa/commit/88630d398e66e1d27986f99745cbec081e1e2e26))
* improve currency rate fallback logic ([#478](https://github.com/kantorge/yaffa/issues/478)) ([c1cf4fe](https://github.com/kantorge/yaffa/commit/c1cf4feba95c4b52a5fd967c3764583bf939fb04))

## [3.1.0](https://github.com/kantorge/yaffa/compare/v3.0.2...v3.1.0) (2026-05-10)


### 🛠️ Chores

* **deps-dev:** bump phpunit/phpunit ([da7172d](https://github.com/kantorge/yaffa/commit/da7172d4c1fb1b2f1eb9200552fc350142f20449))
* **deps-dev:** bump phpunit/phpunit from 11.5.55 to 12.5.22 in the composer group across 1 directory ([edad93f](https://github.com/kantorge/yaffa/commit/edad93f3839fa6db8be1ec804556ad326486aa9a))
* **deps-dev:** bump postcss ([fde37f5](https://github.com/kantorge/yaffa/commit/fde37f54e4daf5ecfd90d137c157dff0c4445ecd))
* **deps-dev:** bump postcss from 8.5.6 to 8.5.13 in the npm_and_yarn group across 1 directory ([584405b](https://github.com/kantorge/yaffa/commit/584405bedebc1dca90476aceaa25e5ba4280730b))
* **deps:** bump axios from 1.15.0 to 1.16.0 in the npm_and_yarn group across 1 directory ([e115fd9](https://github.com/kantorge/yaffa/commit/e115fd9a688e7946e59216018c3d81e321563419), [1e32beb](https://github.com/kantorge/yaffa/commit/1e32beb35e37afa3dad6e3ce64038e0528a2f37c))
* **deps:** bump follow-redirects ([c3cbde6](https://github.com/kantorge/yaffa/commit/c3cbde609564dad6669511e0466c7ef364bbaa3f))
* **deps:** bump follow-redirects from 1.15.11 to 1.16.0 in the npm_and_yarn group across 1 directory ([1daef94](https://github.com/kantorge/yaffa/commit/1daef947f962e5cfc9685b168a2181609c31413a))
* stream apache/php errors to container stdout and stderr ([#413](https://github.com/kantorge/yaffa/issues/413)) ([9495334](https://github.com/kantorge/yaffa/commit/94953341a234def2ccbf43ce0ca99940265c9d37))


### 📚 Documentation

* added various user-focused product specifications ([93d26b7](https://github.com/kantorge/yaffa/commit/93d26b7f4f14ace2b8d8f2e9927d8bd542172716), [25fdad1](https://github.com/kantorge/yaffa/commit/25fdad1daab0a39b19ea5daa04f39c9273b768bf))


### ✨ Features

* enhance Google Drive integration and file disposition ([#477](https://github.com/kantorge/yaffa/issues/477)) ([9e52171](https://github.com/kantorge/yaffa/commit/9e5217162fd630274f0aa6decdc80105207a3478))


### 🐛 Bug Fixes

* improve process and UI for investment price setup testing ([#472](https://github.com/kantorge/yaffa/issues/472)) ([ba724fb](https://github.com/kantorge/yaffa/commit/ba724fb5ce52f410efad998959f4522a5294398d))
* more detailed category removal checks ([#471](https://github.com/kantorge/yaffa/issues/471)) ([e02c605](https://github.com/kantorge/yaffa/commit/e02c60581d36e95310a9fe5c6dfe274a0512e39c))
* update dependency ([1a3c185](https://github.com/kantorge/yaffa/commit/1a3c1852bdfa2b02ada96c79129387dc7ad83048), [a82e8e3](https://github.com/kantorge/yaffa/commit/a82e8e38963f251acba1c00b0b4d0abcde035697))


### 🧪 Tests

* cover the Docker image behavior with tests ([076f964](https://github.com/kantorge/yaffa/commit/076f964183bb1bad28160d2f675a949780bec7f4))

## [3.0.2](https://github.com/kantorge/yaffa/compare/v3.0.1...v3.0.2) (2026-04-12)


### 📚 Documentation

* add and extend agents and guides for  product documentation ([e0cba67](https://github.com/kantorge/yaffa/commit/e0cba6730eb59ea65a6bd8ebf248b5c596ca2d55))
* add business specification of some basic building blocks ([57f3e7e](https://github.com/kantorge/yaffa/commit/57f3e7e2fe9e9137d71ea0ee5547ef5b2312f1fc))


### 🐛 Bug Fixes

* correct transaction type comparisons in ResultsCard after v3 enum migration ([7326018](https://github.com/kantorge/yaffa/commit/7326018dec864e040bd96050968090ad75a6e2a3))
* correct transaction type comparisons in ResultsCard after v3 enum migration ([10fdd1a](https://github.com/kantorge/yaffa/commit/10fdd1a34d9bdeccc1132a3441b841545ffc97bd))
* remove obsolate documentation of Payee model ([efedbfa](https://github.com/kantorge/yaffa/commit/efedbfa5d95c39698305daa42bc473efb3fd9925))

## [3.0.1](https://github.com/kantorge/yaffa/compare/v3.0.0...v3.0.1) (2026-04-11)

### 🐛 Bug Fixes

- ability to clear selections on the payee form ([020a17d](https://github.com/kantorge/yaffa/commit/020a17dba010ddaa78bca2892c0b321421a356ac))
- remove incorrectly applied static label ([652c422](https://github.com/kantorge/yaffa/commit/652c422997f25944c3b58f8776178e87f30a74bd))


## [3.0.0](https://github.com/kantorge/yaffa/compare/v2.3.1...v3.0.0) (2026-04-11)

### ⚠ BREAKING CHANGES

- several API endpoints have been restructured and versioned
- minimum required PHP version increased from 8.3 to 8.4
- transaction types are now defined as an ENUM instead of database records and cannot be programmatically reverted

See [UPGRADE.md](UPGRADE.md) for a detailed list of breaking changes and migration steps.

### ✨ Features

- feat(ai): optional AI-powered document processing (upload, email, Google Drive) with draft transaction extraction and review flow ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- feat(ui): improved reporting layouts ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- feat(transaction): automatically merge similar transaction items after saving ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- feat(transaction): reuse past transaction item statistics for faster data entry ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))

### 🛠️ Chores

- **deps-dev:** bump minimatch ([#424](https://github.com/kantorge/yaffa/issues/424)) ([1ca35e0](https://github.com/kantorge/yaffa/commit/1ca35e0867762f8eae8888b16574789a464067fb))
- **deps-dev:** bump vite from 7.3.1 to 7.3.2 in the npm_and_yarn group across 1 directory ([3f78ef0](https://github.com/kantorge/yaffa/commit/3f78ef0e2d2361d55e1938e2b6c5fa40f6524e18))
- **deps-dev:** bump vite in the npm_and_yarn group across 1 directory ([741a6f2](https://github.com/kantorge/yaffa/commit/741a6f2f1bac5ef433fdbf764d3f94bb0bb2d44a))
- **deps:** bump axios from 1.13.5 to 1.15.0 in the npm_and_yarn group across 1 directory ([db39122](https://github.com/kantorge/yaffa/commit/db39122938a61636b3a4cf6a79dc678340101231))
- **deps:** bump axios in the npm_and_yarn group across 1 directory ([ed2cf99](https://github.com/kantorge/yaffa/commit/ed2cf99a715d2e2f9a2e33a6b065901b82d2cb13))
- **deps:** bump phpseclib/phpseclib ([481c675](https://github.com/kantorge/yaffa/commit/481c675b47a83ed6e5ecc180e367e07728dc7aca))
- **deps:** bump phpseclib/phpseclib from 3.0.50 to 3.0.51 in the composer group across 1 directory ([2652ba0](https://github.com/kantorge/yaffa/commit/2652ba0f6e30c6eac406bc3666ed9cb10cab04e5))
- **deps:** bump the npm_and_yarn group across 1 directory with 3 updates ([54eaf9d](https://github.com/kantorge/yaffa/commit/54eaf9d1fab0a91b6e5664bd925b4596dc67a176))
- **deps:** bump the npm_and_yarn group across 1 directory with 3 updates ([b957124](https://github.com/kantorge/yaffa/commit/b957124050216ecf448a9d5b50f461a9bb4da2e9))
- **deps:** update mathjs to v15.2.0 and update lockfiles ([225269e](https://github.com/kantorge/yaffa/commit/225269e8db498b2c0382cf2f21abb8d6e1d5466e))
- **deps:** update peer field handling in package-lock ([4ad63be](https://github.com/kantorge/yaffa/commit/4ad63beb6897511a28120bb415c2f78f420a1fd5))

### 🎡 Continuous Integration

- add optional contributor docker build workflow ([#419](https://github.com/kantorge/yaffa/issues/419)) ([9d636c3](https://github.com/kantorge/yaffa/commit/9d636c37f0b7749fcffbebc8039f3ee563cbbcdf))
- minor adjustment to contributor Docker action ([23ee32d](https://github.com/kantorge/yaffa/commit/23ee32d8e27b23511e4559abf3bc9ffea5ba9043))

### 📚 Documentation

- V3 migration guide ([1ff1160](https://github.com/kantorge/yaffa/commit/1ff1160dab78c2bb3f1f10b3d3caffa8ef8365e9))
- fix some outdated Copilot instructions ([dc4018f](https://github.com/kantorge/yaffa/commit/dc4018f07eaec01cc93acf1d0ab173478b80fca1))

### 🐛 Bug Fixes

- fix(cache): resolve invalidation bug ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- fix(account): UI issue when deleting an account ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- fix(categories): UI issue when deleting categories ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- add mysql to the Docker-based installation for the MySQL dump ([c214363](https://github.com/kantorge/yaffa/commit/c2143632af7abd9ce595246a28095961dc4cf87c))
- auto-merging command performance ([0b90650](https://github.com/kantorge/yaffa/commit/0b906502493604b6d0b31a100f61af46ec554a11))
- Docker build settings ([52cd878](https://github.com/kantorge/yaffa/commit/52cd878139f362eb0599d9ccb4f2c649c253a8d8))
- Docker folder permissions ([5f2465a](https://github.com/kantorge/yaffa/commit/5f2465a271b8ef4f9d8d9a27068798324fc3d56d))
- improvements of Hungarian translation ([90a1c48](https://github.com/kantorge/yaffa/commit/90a1c48e49c49de62b254f37a8a723247f8e7482))
- investment price retry mechanism ([59f1fb7](https://github.com/kantorge/yaffa/commit/59f1fb78b1d2cd2b5cfdfdde64c9229a16efd567))
- minor translation issues ([f80ec30](https://github.com/kantorge/yaffa/commit/f80ec30131d4ed7a3c66b50d63dcf17c778f99b9))
- NPM updates ([4750bb7](https://github.com/kantorge/yaffa/commit/4750bb743c1c80652df033aedd508fb0fc16e980))
- redesign investment price provider architecture ([#452](https://github.com/kantorge/yaffa/issues/452)) ([9d0cee4](https://github.com/kantorge/yaffa/commit/9d0cee4a7e84bed71496240078dd3f9bee6bce03))
- restrict AI settings updates in sandbox mode ([84c61e6](https://github.com/kantorge/yaffa/commit/84c61e6d02953586f456590cfe3481aa143408ff))
- risky tests ([fd3484e](https://github.com/kantorge/yaffa/commit/fd3484e2786f4ae58919a83b62c91d2c3f7f7f2f))
- transaction deletion behavior ([#447](https://github.com/kantorge/yaffa/issues/447)) ([e99c0ab](https://github.com/kantorge/yaffa/commit/e99c0ab39257201689058974fca04710aea9393b))
- translation related fixes and improvements ([41615e9](https://github.com/kantorge/yaffa/commit/41615e9c3e093c87a8537ead59f2617dee4684c3))

### 🚀 Performance Improvements

- **db:** add composite indexes for query performance ([7d4976d](https://github.com/kantorge/yaffa/commit/7d4976d22b045115982e2315bdd01685c12b92de))

### 🔨 Code Refactoring

- refactor: restructure internal file and folder organization ([5973a19](https://github.com/kantorge/yaffa/commit/5973a193fd5b7291432db3ae90166fd2fdb56378))
- **api:** unify date filtering logic for reports ([1b36ae4](https://github.com/kantorge/yaffa/commit/1b36ae435537d3f2a4bc23a7fdc20788717c0f65))
- move AI step handling into dedicated gateway and recorder ([#448](https://github.com/kantorge/yaffa/issues/448)) ([97689db](https://github.com/kantorge/yaffa/commit/97689db2f18c76d34ef52caa9621574cb8500acd))
- Vue event handlers to use arrow functions ([#449](https://github.com/kantorge/yaffa/issues/449)) ([e125cf8](https://github.com/kantorge/yaffa/commit/e125cf8611872fda06450cb0cf640c9edd9fed52))

### 🧪 Tests

- **browser:** improve payee selection in transaction modal test ([3f277e7](https://github.com/kantorge/yaffa/commit/3f277e72ca60cf8d5a59d7e9239a48f4d4c172ed))

## [2.3.1](https://github.com/kantorge/yaffa/compare/v2.3.0...v2.3.1) (2026-03-26)

### 🛠️ Chores

- added Artisan command to check V3 compatibility ([7760f3f](https://github.com/kantorge/yaffa/commit/7760f3f959fb4afb4978fb05456bbaac7ba1d748))

## [2.3.0](https://github.com/kantorge/yaffa/compare/v2.2.0...v2.3.0) (2026-01-25)

### 🛠️ Chores

- **deps:** bump lodash in the npm_and_yarn group across 1 directory ([bf19b78](https://github.com/kantorge/yaffa/commit/bf19b78927004a5ebea71e53b29ca4f15bb76f0b))

### 🎡 Continuous Integration

- improve release workflow ([3fcc0c4](https://github.com/kantorge/yaffa/commit/3fcc0c47431f35ab97d9f1273b155f11a753ebe0))

### ✨ Features

- Implement improvements to investment price list view and related components ([#369](https://github.com/kantorge/yaffa/issues/369)) ([e702713](https://github.com/kantorge/yaffa/commit/e702713f8dde52a93318897690051429fb38f02b))

## [2.2.0](https://github.com/kantorge/yaffa/compare/v2.1.0...v2.2.0) (2026-01-18)

### 🛠️ Chores

- add a helper to deal with Bootstrap breakpoints ([359315c](https://github.com/kantorge/yaffa/commit/359315c053a053647ecbb040cf22aa78a8902ada))
- Laravel 12.47.0 Shift ([#385](https://github.com/kantorge/yaffa/issues/385)) ([f10fcc0](https://github.com/kantorge/yaffa/commit/f10fcc068cc4b4523b329e9dde51707799a8b77f))
- remove unused Codacy code coverage in favor of a local command ([689ffd8](https://github.com/kantorge/yaffa/commit/689ffd8b85451e7781771687f6539cb7d1dd86fa))

### ✨ Features

- Adds French language support and improves translation handling ([#386](https://github.com/kantorge/yaffa/issues/386)) ([c4ca825](https://github.com/kantorge/yaffa/commit/c4ca825ee04423c586f16edce6549e870cd298ce))

### 🐛 Bug Fixes

- adjust Bootstrap breakpoints for transaction forms ([5ca7c51](https://github.com/kantorge/yaffa/commit/5ca7c51b93735e0d61bc3796a0d38cdb8ac4473e))
- broken CSV import page ([53f30bc](https://github.com/kantorge/yaffa/commit/53f30bcfd59f088995fd513add1fc54eed688ac9))
- new transaction button behavior on account detail page ([146384a](https://github.com/kantorge/yaffa/commit/146384ab2ef42cddf1693ab8eb7ec5df93353434))
- payee default category properly saved ([6b81735](https://github.com/kantorge/yaffa/commit/6b81735969dd29489d1192119b3bbb3898ebd726))
- various missing translations ([e84b05d](https://github.com/kantorge/yaffa/commit/e84b05de90f7afa7d05ec33f3f788254cc52e1bc))

### 🚀 Performance Improvements

- Improves currency caching and transaction currency loading ([#384](https://github.com/kantorge/yaffa/issues/384)) ([b0cf9a5](https://github.com/kantorge/yaffa/commit/b0cf9a58613bfe26ff87c7d5c6cbc7c4d5566cb8))

## [2.1.0](https://github.com/kantorge/yaffa/compare/v2.0.0...v2.1.0) (2026-01-03)

### 🛠️ Chores

- **deps-dev:** bump node-forge ([#361](https://github.com/kantorge/yaffa/issues/361)) ([54e73e8](https://github.com/kantorge/yaffa/commit/54e73e83dee6d9f6be60f550bcec012871c51600))

### 📚 Documentation

- extend the upgrade guide ([250bf18](https://github.com/kantorge/yaffa/commit/250bf1815e70f54722700a49e354909bd48186a8))
- remove unused setting from .env example ([31379ce](https://github.com/kantorge/yaffa/commit/31379ce2230531700ab6bcc497d14ff6d5b1125b))

### ✨ Features

- investment usability improvements ([#377](https://github.com/kantorge/yaffa/issues/377)) ([a901a71](https://github.com/kantorge/yaffa/commit/a901a7177198831eba278023366eb7c5461883a9))

### 🐛 Bug Fixes

- investment transaction modal dialog UI issues ([360a609](https://github.com/kantorge/yaffa/commit/360a609e7c5cf0a8ecb71d85e56d8d86d3d2d7d0))
- risky Dusk test ([386996f](https://github.com/kantorge/yaffa/commit/386996fe77024205b58d448f3e8c283674ebbc90))

## [2.0.0](https://github.com/kantorge/yaffa/compare/v1.15.1...v2.0.0) (2025-12-19)

### 🛠️ Chores

- composer update ([142326a](https://github.com/kantorge/yaffa/commit/142326a271959e4c2ceaa799aebbd61d8ae820ac))
- **deps-dev:** bump js-yaml ([ff6de72](https://github.com/kantorge/yaffa/commit/ff6de72075b0a5add35d0f6369a4fa8e642f3959))
- **deps:** bump symfony/http-foundation ([c3acc8c](https://github.com/kantorge/yaffa/commit/c3acc8c9528e6e611cf618249c18d076fd8c3dda))
- release 2.0.0 ([f364fc1](https://github.com/kantorge/yaffa/commit/f364fc1a03a608666f45fbb2182745041412a334))

## [1.15.1](https://github.com/kantorge/yaffa/compare/v1.15.0...v1.15.1) (2025-10-03)

### 🐛 Bug Fixes

- account default date range behavior ([#335](https://github.com/kantorge/yaffa/issues/335)) ([e037873](https://github.com/kantorge/yaffa/commit/e037873814ac47762455a7a47bea7a6a0cef0230))
- amount field behavior for transfer transactions ([48b7bc2](https://github.com/kantorge/yaffa/commit/48b7bc20f9f0f303915899a3bc58cf54deb31e0a))
- improvements based on Gemini code review ([5952882](https://github.com/kantorge/yaffa/commit/59528829af54a8ca2d4459c7e2534cd012c28767))
- transaction item message for transfer transactions ([b429bfd](https://github.com/kantorge/yaffa/commit/b429bfdf87ce13c4f6b15b908f6455e92df96fcc))

## [1.15.0](https://github.com/kantorge/yaffa/compare/v1.14.0...v1.15.0) (2025-10-01)

### 🛠️ Chores

- npm update ([0a2ac09](https://github.com/kantorge/yaffa/commit/0a2ac091815fc1a360c7d2050d73a123581debb4))
- release 1.15.0 ([30fae20](https://github.com/kantorge/yaffa/commit/30fae208dfaa34ceae18c0c3eeef1572949b0326))

### ✨ Features

- added option to load transactions by default in account view ([#333](https://github.com/kantorge/yaffa/issues/333)) ([3c0b8c0](https://github.com/kantorge/yaffa/commit/3c0b8c0f1dfd5aa555ec6c24d1f30ce7f607dd41))

### 🐛 Bug Fixes

- package.json & package-lock.json to reduce vulnerabilities ([#324](https://github.com/kantorge/yaffa/issues/324)) ([411bdb2](https://github.com/kantorge/yaffa/commit/411bdb2dc0f720f59534f580175a915fc70ced68))
- package.json & package-lock.json to reduce vulnerabilities ([#325](https://github.com/kantorge/yaffa/issues/325)) ([9547680](https://github.com/kantorge/yaffa/commit/95476807fe42f89cfc0e4cb90493dfac8ff0e69c))
- upgrade axios from 1.10.0 to 1.11.0 ([#321](https://github.com/kantorge/yaffa/issues/321)) ([ee30180](https://github.com/kantorge/yaffa/commit/ee301800dae6fb57a7cee9bc1bd8b9e27a35d7c0))
- upgrade bootstrap from 5.3.7 to 5.3.8 ([#329](https://github.com/kantorge/yaffa/issues/329)) ([01b73d0](https://github.com/kantorge/yaffa/commit/01b73d0563be7ee0195685b69b061381c3da6923))
- upgrade datatables.net-bs5 from 2.3.2 to 2.3.3 ([#330](https://github.com/kantorge/yaffa/issues/330)) ([4dc787c](https://github.com/kantorge/yaffa/commit/4dc787ce1a9f7dd3958b94e54097e04a2952b3f9))
- upgrade datatables.net-responsive-bs5 from 3.0.4 to 3.0.5 ([#320](https://github.com/kantorge/yaffa/issues/320)) ([f068b19](https://github.com/kantorge/yaffa/commit/f068b19ac0492b15dacd914edbc92fb3ac72f7f1))
- upgrade vue from 3.5.16 to 3.5.17 ([#319](https://github.com/kantorge/yaffa/issues/319)) ([3d4b44a](https://github.com/kantorge/yaffa/commit/3d4b44a858b6e5b8fdbdd754ff6bb4150f7768b4))
- upgrade vue from 3.5.17 to 3.5.20 ([#328](https://github.com/kantorge/yaffa/issues/328)) ([0d09dff](https://github.com/kantorge/yaffa/commit/0d09dff52c8688582ad84a189ba0d8714e066a1c))
- upgrade webpack from 5.100.1 to 5.101.3 ([#327](https://github.com/kantorge/yaffa/issues/327)) ([11e4491](https://github.com/kantorge/yaffa/commit/11e44917c1fece22e55b1e2a7e96c7251c65d083))
- upgrade webpack from 5.99.9 to 5.100.1 ([ad83b7f](https://github.com/kantorge/yaffa/commit/ad83b7ff91ecad0f9cfe1897e01ac0f04327232d))

## [1.14.0](https://github.com/kantorge/yaffa/compare/v1.13.10...v1.14.0) (2025-07-19)

### 🛠️ Chores

- added some test investment data ([b63927d](https://github.com/kantorge/yaffa/commit/b63927d6ee6b0a84d3f6e67a0e20945e6f3fba59))
- **deps:** bump league/commonmark ([c169bf9](https://github.com/kantorge/yaffa/commit/c169bf901a4d0ac3007be4b4b213fe4e1d96d675))
- **deps:** bump sweetalert2 ([2784e30](https://github.com/kantorge/yaffa/commit/2784e3095979f75d699e0e9bd6fabfe8f7c23444))
- **deps:** bump the npm_and_yarn group across 1 directory with 2 updates ([#312](https://github.com/kantorge/yaffa/issues/312)) ([5ac6d03](https://github.com/kantorge/yaffa/commit/5ac6d0369619f337137675fe56d1a4dd2dff102b))
- linter settings ([78879bb](https://github.com/kantorge/yaffa/commit/78879bb3cc89e2c5e13864a1792c55766afdad02))
- package updates and fixes ([e1b2a51](https://github.com/kantorge/yaffa/commit/e1b2a5190f98ef55d52538e4fcb27fcba54add7b))

### ✨ Features

- investment display UI improvement ([79d405d](https://github.com/kantorge/yaffa/commit/79d405d42df476657cc9015c276b4f99da519281))

### 🐛 Bug Fixes

- Codacy token usage in automated-tests.yml ([e519aad](https://github.com/kantorge/yaffa/commit/e519aad3d2a0e091cb120c9beafd7a54fab73766))
- currency label handling in the transaction forms ([38b5941](https://github.com/kantorge/yaffa/commit/38b5941ea493ab2680af0a3a8f55670081203a8b))
- date constraints on the investment display ([193fe1e](https://github.com/kantorge/yaffa/commit/193fe1eb6efeb3a4fc3f0a3bdcf88cbce2bbe440))
- investment transaction form usability ([be62600](https://github.com/kantorge/yaffa/commit/be626003a9fbcac17c969d0b16791a0b761b46aa))
- minor updates and fixes ([52a4a56](https://github.com/kantorge/yaffa/commit/52a4a56ddca5a33de87279fb0b646a4b91d672d5))
- sandbox reset timer message wording ([efcbe5c](https://github.com/kantorge/yaffa/commit/efcbe5c6d134bb1092334fc758035ca13614ff47))
- site domain update ([67946cf](https://github.com/kantorge/yaffa/commit/67946cf11075bdc5c757b0e0b8a08845283f634e))
- translation error on investment transaction details ([b57776f](https://github.com/kantorge/yaffa/commit/b57776f7dd63a4137a995b6330929426f19dcea0))
- update vulnerabilities ([1c4c107](https://github.com/kantorge/yaffa/commit/1c4c107b7cf6d83233463eacc26643cd1bb51e5f))
- upgrade axios from 1.9.0 to 1.10.0 ([#313](https://github.com/kantorge/yaffa/issues/313)) ([bf76f61](https://github.com/kantorge/yaffa/commit/bf76f6150c316355397039aa11ca189590c9d170))
- upgrade bootstrap from 5.3.5 to 5.3.6 ([82a9366](https://github.com/kantorge/yaffa/commit/82a9366f8981a58b71da09ecad4d4b75a2741960))
- upgrade bootstrap from 5.3.6 to 5.3.7 ([#314](https://github.com/kantorge/yaffa/issues/314)) ([155d887](https://github.com/kantorge/yaffa/commit/155d8870f4249c87b937c13832025c83922af53a))
- upgrade datatables.net-bs5 from 2.3.1 to 2.3.2 ([#315](https://github.com/kantorge/yaffa/issues/315)) ([157dff6](https://github.com/kantorge/yaffa/commit/157dff6dd2d30a4d4ce70bab2f67e476443e7c5d))
- upgrade datatables.net-select-bs5 from 3.0.0 to 3.0.1 ([0312de9](https://github.com/kantorge/yaffa/commit/0312de9be59f6a3d0c282cee453b22fb4a7b9cca))
- upgrade driver.js from 1.3.5 to 1.3.6 ([822d196](https://github.com/kantorge/yaffa/commit/822d196cb1228b4db5ab372f6818a8d53d2178aa))
- upgrade vue from 3.5.13 to 3.5.14 ([04ef963](https://github.com/kantorge/yaffa/commit/04ef963c80170eba204d3e2b15c16eb476c8af40))
- upgrade vue from 3.5.14 to 3.5.16 ([bdd710f](https://github.com/kantorge/yaffa/commit/bdd710f464a8add7da4a79a32f2a8e60109cde43))
- upgrade webpack from 5.99.5 to 5.99.6 ([de80608](https://github.com/kantorge/yaffa/commit/de806089cbc86e26eaa53811bf717797a64a8100))
- upgrade webpack from 5.99.6 to 5.99.7 ([6f97052](https://github.com/kantorge/yaffa/commit/6f9705271c93b7960d59e9f9ba793394861c3d4a))
- upgrade webpack from 5.99.7 to 5.99.9 ([267675c](https://github.com/kantorge/yaffa/commit/267675c58304c2afbb430f52f3188990a5b199f9))

## [1.13.10](https://github.com/kantorge/yaffa/compare/v1.13.9...v1.13.10) (2025-05-04)

### 🛠️ Chores

- update Symfony HTTP client ([cad11e2](https://github.com/kantorge/yaffa/commit/cad11e2f764cf9c39cba94c9cd15200fbe275f47))
- upgrade axios ([99eaee6](https://github.com/kantorge/yaffa/commit/99eaee6aa6f617102beab03d8186f6dd3acd363a))

### 🐛 Bug Fixes

- add Redis and other components to Docker-based installation ([955355f](https://github.com/kantorge/yaffa/commit/955355fbb9048f206e3064fafba1eee365bae946))
- further attempt to handle risky Dusk test ([5683895](https://github.com/kantorge/yaffa/commit/5683895911371b3007c62fb861c074dc35bf0078))
- upgrade bootstrap from 5.3.3 to 5.3.5 ([e09d25b](https://github.com/kantorge/yaffa/commit/e09d25bde6a388b8e111b36c4bffa189c9ec57fd))
- upgrade webpack from 5.98.0 to 5.99.5 ([fd53542](https://github.com/kantorge/yaffa/commit/fd535429714a29e0c68f5f837c1e7a8f7af2a250))

### 🔨 Code Refactoring

- move data formatting from Blade to Vue ([1926827](https://github.com/kantorge/yaffa/commit/1926827b1a5199a025f24d057d0199914d1065fe))

### 🧪 Tests

- optimize some Laravel Dusk tests and their workflow files ([c42b39e](https://github.com/kantorge/yaffa/commit/c42b39e7d8e1acf4793a0302aee7f571a3929643))
- temporarily suspend risky Dusk tests ([bf4d80e](https://github.com/kantorge/yaffa/commit/bf4d80e8dfb3d6c9ac89c8299f2072927404adc8))

## [1.13.9](https://github.com/kantorge/yaffa/compare/v1.13.8...v1.13.9) (2025-03-29)

### 🐛 Bug Fixes

- incorrect casting of boolean config values ([c901248](https://github.com/kantorge/yaffa/commit/c901248d825309f31b3ccd57ccbaaa65e104a2c1))
- monthly summary calculation ([f6e7cbd](https://github.com/kantorge/yaffa/commit/f6e7cbd42125adf74ac77279c916eb05478a9abf))
- package.json & package-lock.json to reduce vulnerabilities ([ec539d7](https://github.com/kantorge/yaffa/commit/ec539d7c54b88c0ae9d0ed30ad8a9687b20abe91))
- risky Dusk test ([8c1dcad](https://github.com/kantorge/yaffa/commit/8c1dcad0f71529bd78e6e8582d8a6904ae405a81))

## [1.13.8](https://github.com/kantorge/yaffa/compare/v1.13.7...v1.13.8) (2025-03-13)

### 🛠️ Chores

- **deps:** bump @babel/runtime ([3419ce1](https://github.com/kantorge/yaffa/commit/3419ce124c7093b4ee1a619df0316987f628e93a))

### 🐛 Bug Fixes

- investment price precision and validation ([94c590a](https://github.com/kantorge/yaffa/commit/94c590ad1bdad793c0d184245664d3832635979a))
- monthly amount calculation error ([cb41442](https://github.com/kantorge/yaffa/commit/cb414425af626a6d3fb104d5485e8529c8d71ae8))
- NPM update to reduce vulnerabilities ([59b89c2](https://github.com/kantorge/yaffa/commit/59b89c23f330402cbc7042bafa011fd30a638aef))
- package.json & package-lock.json to reduce vulnerabilities ([06c8ce6](https://github.com/kantorge/yaffa/commit/06c8ce61bb6cb75ac2b0996eb612c1b7d2451a2b))
- sandbox scheduled command for resetting database ([8b4b896](https://github.com/kantorge/yaffa/commit/8b4b896fc6a4d672c58ece798f0a2c28ff170aaa))

## [1.13.7](https://github.com/kantorge/yaffa/compare/v1.13.6...v1.13.7) (2025-02-24)

### 🐛 Bug Fixes

- account balance calculation ([f201767](https://github.com/kantorge/yaffa/commit/f20176788eca91b0708eeba9434db45a3d88fcc6))

## [1.13.6](https://github.com/kantorge/yaffa/compare/v1.13.5...v1.13.6) (2025-02-24)

### 🛠️ Chores

- NPM updates ([#277](https://github.com/kantorge/yaffa/issues/277)) ([ea9d732](https://github.com/kantorge/yaffa/commit/ea9d732dae003c98f2d67f60973dee4a930f5bc5))

## [1.13.5](https://github.com/kantorge/yaffa/compare/v1.13.4...v1.13.5) (2025-02-19)

### 🐛 Bug Fixes

- broken tag-related reporting links ([#271](https://github.com/kantorge/yaffa/issues/271)) ([49fe073](https://github.com/kantorge/yaffa/commit/49fe0735d8334cd875744dd57ac3855b14cdef22))
- docker installation improvements ([#273](https://github.com/kantorge/yaffa/issues/273)) ([00e6a8e](https://github.com/kantorge/yaffa/commit/00e6a8ee5181b2c73bf518c4a6ba2c44494b68f2))

## [1.13.4](https://github.com/kantorge/yaffa/compare/v1.13.3...v1.13.4) (2025-02-15)

### 🐛 Bug Fixes

- issues when deleting investment groups ([d9abbf1](https://github.com/kantorge/yaffa/commit/d9abbf140b7218e58beb3d01069e30b5a587dd67))
- risky investment tests ([e1659e0](https://github.com/kantorge/yaffa/commit/e1659e02688349729a62867dd5a8aa9a126f238d))

## [1.13.3](https://github.com/kantorge/yaffa/compare/v1.13.2...v1.13.3) (2025-02-11)

### 🐛 Bug Fixes

- currency local in the transactions report ([8caa969](https://github.com/kantorge/yaffa/commit/8caa9695e9efbbf5ef2fb4c52733294091a7f4c7))

## [1.13.2](https://github.com/kantorge/yaffa/compare/v1.13.1...v1.13.2) (2025-02-09)

### 🐛 Bug Fixes

- allow decimal opening balance with enforced boundaries ([786bd5c](https://github.com/kantorge/yaffa/commit/786bd5ccd993c41e8eae5ce3d1f3a961f7e9a3ba))
- improve the Docker-related assets and instructions ([9b30c31](https://github.com/kantorge/yaffa/commit/9b30c31d73b64507802dcea9f480fd23942fee58))

## [1.13.1](https://github.com/kantorge/yaffa/compare/v1.13.0...v1.13.1) (2025-01-14)

### 🐛 Bug Fixes

- broken breadcrumbs for the merge payees view ([43996f3](https://github.com/kantorge/yaffa/commit/43996f3b764d1d7c181a4d7642889b46c3831366))
- Docker action ([#262](https://github.com/kantorge/yaffa/issues/262)) ([72d8bbe](https://github.com/kantorge/yaffa/commit/72d8bbe5586b500bf4bef02027757d2293b4914e))
- Docker build action trigger ([8ddaaad](https://github.com/kantorge/yaffa/commit/8ddaaad259c17ed73d42394cb435a27b6fda71e4))
- Docker workflow triggers ([d5f8016](https://github.com/kantorge/yaffa/commit/d5f80161da2115c31c8e02dcbdf4de086616c7af))
- Docker-related clarification in the .env.example file ([6f63f2f](https://github.com/kantorge/yaffa/commit/6f63f2fd24e34fcf58a5f12fc3b02d154ba93795))
- GitHub action settings for Docker build ([b1b5a97](https://github.com/kantorge/yaffa/commit/b1b5a97d02fb6e74f2543adeeab809f11ebd6733))

## [1.13.0](https://github.com/kantorge/yaffa/compare/v1.12.3...v1.13.0) (2025-01-11)

### 🛠️ Chores

- NPM build ([012311d](https://github.com/kantorge/yaffa/commit/012311dc3bc6b7d84ea3450b9be57e336f183840))

### 📚 Documentation

- minor cleanup of the readme ([a3f5062](https://github.com/kantorge/yaffa/commit/a3f5062433a64cf4b26b3b01dd6a8cfcf43834d7))

### ✨ Features

- Docker assets ([#261](https://github.com/kantorge/yaffa/issues/261)) ([d3d95f2](https://github.com/kantorge/yaffa/commit/d3d95f2baa4c5d81eadf813d906d78c5ea31aa3f))
- sandbox login helper ([5e4118f](https://github.com/kantorge/yaffa/commit/5e4118f7110959c460cff0320daa7f3d8c9c40b8))

### 🐛 Bug Fixes

- investment scrape form behavior ([707a1f4](https://github.com/kantorge/yaffa/commit/707a1f4c8686ccafed07a0e97f714139c4a2ce87))

## [1.12.3](https://github.com/kantorge/yaffa/compare/v1.12.2...v1.12.3) (2024-12-27)

### 🐛 Bug Fixes

- breadcrumb for the investment price form ([5fc3880](https://github.com/kantorge/yaffa/commit/5fc3880b3ade3df393d27d1d96eb0a316c7e6866))

## [1.12.2](https://github.com/kantorge/yaffa/compare/v1.12.1...v1.12.2) (2024-12-26)

### 🐛 Bug Fixes

- currency rate data type ([#253](https://github.com/kantorge/yaffa/issues/253)) ([e7cec67](https://github.com/kantorge/yaffa/commit/e7cec67596b3d694392ef9dece2a46a4b7a1dd07))

## [1.12.1](https://github.com/kantorge/yaffa/compare/v1.12.0...v1.12.1) (2024-12-24)

### 🛠️ Chores

- npm update ([00f8918](https://github.com/kantorge/yaffa/commit/00f89187726e94851bff46ae1d495bfc4f6b43c4))

### 📚 Documentation

- update links in readme.md ([53ca993](https://github.com/kantorge/yaffa/commit/53ca993f42402836a279e97b5eeefd567477f756))

### 🐛 Bug Fixes

- improve MariaDB compatibility ([dfdedbd](https://github.com/kantorge/yaffa/commit/dfdedbdca75706fbd144c47567aafa5a9f283e90))
- minor fixes and code cleanups ([8e4c81b](https://github.com/kantorge/yaffa/commit/8e4c81b6600caf109aa0914997bcf3c8454c93aa))
- package.json & package-lock.json to reduce vulnerabilities ([350b2ce](https://github.com/kantorge/yaffa/commit/350b2ce6575538a85cebebb7fcc9b9fba1e7deb9))
- package.json & package-lock.json to reduce vulnerabilities ([#243](https://github.com/kantorge/yaffa/issues/243)) ([bc94c14](https://github.com/kantorge/yaffa/commit/bc94c1498cd24ab897dc51ce071b47aa217d3ee5))
- upgrade webpack from 5.95.0 to 5.96.1 ([#244](https://github.com/kantorge/yaffa/issues/244)) ([ce61ab4](https://github.com/kantorge/yaffa/commit/ce61ab43e94fb50d60f8a435b40ca8e149a53617))

## [1.12.0](https://github.com/kantorge/yaffa/compare/v1.11.0...v1.12.0) (2024-11-24)

### ✨ Features

- web scraping as investment price provider ([2c31ae5](https://github.com/kantorge/yaffa/commit/2c31ae5c638aff2b8a4c6721a05e272caf2bd564))

### 🐛 Bug Fixes

- incorrect investment unique constraints ([2cce066](https://github.com/kantorge/yaffa/commit/2cce06699c9edca2617c417877fc86d5493b1d4e))
- typo in some function names ([f6aaeac](https://github.com/kantorge/yaffa/commit/f6aaeacdb7153d119f044613f41d8d9061f7bfdc))

## [1.11.0](https://github.com/kantorge/yaffa/compare/v1.10.1...v1.11.0) (2024-11-04)

### 🛠️ Chores

- **deps:** bump the npm_and_yarn group across 1 directory with 3 updates ([a74b77b](https://github.com/kantorge/yaffa/commit/a74b77bf7d3fc7b9be1d935967e7db11312978c7))
- development package added to handle .env files ([41982a5](https://github.com/kantorge/yaffa/commit/41982a54367422402714565951da3e8449983d10))
- NPM update ([3ea7e8f](https://github.com/kantorge/yaffa/commit/3ea7e8f1ae387c23e78708ea20457f2993040f0a))
- NPM update ([b399533](https://github.com/kantorge/yaffa/commit/b3995337669cc86a517b4aa0c06fb2ca423fc20f))

### ✨ Features

- extend the default assets for new registrations ([#231](https://github.com/kantorge/yaffa/issues/231)) ([641866b](https://github.com/kantorge/yaffa/commit/641866b9cc4d16ce9ede5b794ac3e98ace714e72))
- new logo ([e938bed](https://github.com/kantorge/yaffa/commit/e938bedfc086082329698dc4042c6c7863b3af8b))

### 🐛 Bug Fixes

- add missing translations ([#232](https://github.com/kantorge/yaffa/issues/232)) ([3317fe9](https://github.com/kantorge/yaffa/commit/3317fe959d1d4326988874feec0185660e1c6237))
- incorrect sorting in schedule table ([e76cb3a](https://github.com/kantorge/yaffa/commit/e76cb3aa8958f14a1c1e8688482e69cfde2240a6))
- investment timeline behavior ([#235](https://github.com/kantorge/yaffa/issues/235)) ([d48fa59](https://github.com/kantorge/yaffa/commit/d48fa59cd0d1c6201d144cb40f540ec46e997ddf))
- minor styling ([227a5dc](https://github.com/kantorge/yaffa/commit/227a5dccd1cb827cfcdd509638b43af9022a7617))
- schedule replacement next date handling error ([16417af](https://github.com/kantorge/yaffa/commit/16417afb28b4504b01efe4ca27c59124c9106e6e))
- transaction item comment for cloning ([#233](https://github.com/kantorge/yaffa/issues/233)) ([0b98017](https://github.com/kantorge/yaffa/commit/0b98017f9824453ce85c65821b1b7430b4b1f2c8))
- typo ([a15b471](https://github.com/kantorge/yaffa/commit/a15b4719cfe20ee7df6144d80a43c77b622e4010))
- unreliable Dusk test ([36f9bbe](https://github.com/kantorge/yaffa/commit/36f9bbe78c90a973ddbb81186d13adde1dca94dd))
- upgrade multiple dependencies with Snyk ([#221](https://github.com/kantorge/yaffa/issues/221)) ([fcb28ac](https://github.com/kantorge/yaffa/commit/fcb28ac5184c44b144451d89a0b4e2c8b9bda3b8))

## [1.10.1](https://github.com/kantorge/yaffa/compare/v1.10.0...v1.10.1) (2024-10-06)

### 🐛 Bug Fixes

- better handling of decimal separators in math inputs ([04466ca](https://github.com/kantorge/yaffa/commit/04466ca1b58725a602904b46e4ec96f6c99bd01b))

## [1.10.0](https://github.com/kantorge/yaffa/compare/v1.9.0...v1.10.0) (2024-10-06)

### 🛠️ Chores

- composer update ([fe69878](https://github.com/kantorge/yaffa/commit/fe698781e3758fcdb70c570fb8e53f6aae0102b0))
- npm update ([89e3d1b](https://github.com/kantorge/yaffa/commit/89e3d1ba4dfcea8ac33eef50819876c49dc7fd95))

### ✨ Features

- default category aggregation for better budgeting view ([afaa163](https://github.com/kantorge/yaffa/commit/afaa1632a720948405c1edf1b9f30e9b4a860a72))

### 🐛 Bug Fixes

- add some missing translations for Hungarian, and related fixes ([#228](https://github.com/kantorge/yaffa/issues/228)) ([1382fb3](https://github.com/kantorge/yaffa/commit/1382fb301b531f47fe79b70d38bceb41a1eac114))
- upgrade jstree from 3.3.16 to 3.3.17 ([1ee7151](https://github.com/kantorge/yaffa/commit/1ee7151d96e6bd18498ec4aab7d2633fef50bf6e))
- upgrade vue from 3.4.38 to 3.5.0 ([219b7b2](https://github.com/kantorge/yaffa/commit/219b7b22446d6498a5fe05016b12624416d3eb68))
- upgrade vue from 3.5.0 to 3.5.1 ([#223](https://github.com/kantorge/yaffa/issues/223)) ([66cf038](https://github.com/kantorge/yaffa/commit/66cf038d60f15e035f05d2e35ddbcfceab93ded0))
- upgrade vue from 3.5.1 to 3.5.5 ([4854dbc](https://github.com/kantorge/yaffa/commit/4854dbc72fd35ec21fac511d97e751faba1e3158))

## [1.9.0](https://github.com/kantorge/yaffa/compare/v1.8.3...v1.9.0) (2024-09-15)

### 🛠️ Chores

- **deps-dev:** bump elliptic ([370a9df](https://github.com/kantorge/yaffa/commit/370a9df4e4ad7fad51539da3fc0e123672f85c1e))
- **deps-dev:** bump ws in the npm_and_yarn group across 1 directory ([4f2d652](https://github.com/kantorge/yaffa/commit/4f2d652c928464359163fe94888cbfbc8cb673d2))
- **deps:** bump the npm_and_yarn group across 1 directory with 4 updates ([#219](https://github.com/kantorge/yaffa/issues/219)) ([915d66e](https://github.com/kantorge/yaffa/commit/915d66e6c4c61d88c0f91916151bb67bc8fa4316))
- **main:** release kantorge/yaffa 1.7.2 ([4e23e98](https://github.com/kantorge/yaffa/commit/4e23e9883491cf1e1e93ee6ba165b50bf19a7a10))
- **main:** release kantorge/yaffa 1.7.3 ([1c12457](https://github.com/kantorge/yaffa/commit/1c12457f899a4f88bd1c414adb9a97b2bb1b8930))
- **main:** release kantorge/yaffa 1.7.4 ([46e4d8b](https://github.com/kantorge/yaffa/commit/46e4d8be284408c9ec67eb3e9b035c4a92899281))
- **main:** release kantorge/yaffa 1.8.0 ([fff4639](https://github.com/kantorge/yaffa/commit/fff46399816be2fd74ec805eb576e3822ca325c5))
- **main:** release kantorge/yaffa 1.8.1 ([916d1ef](https://github.com/kantorge/yaffa/commit/916d1ef72d2607d561dc82721d7745a464d95146))
- **main:** release kantorge/yaffa 1.8.2 ([ab8e492](https://github.com/kantorge/yaffa/commit/ab8e492af68e99ad34cea0b7157e3783cec4cb4d))
- **main:** release kantorge/yaffa 1.8.3 ([6348f73](https://github.com/kantorge/yaffa/commit/6348f73a932295018c91ec1b5aca0ea0570e1115))
- npm update ([43fb9ad](https://github.com/kantorge/yaffa/commit/43fb9ada8ab3bd830bf5657ffdd14c5bab5c7e72))
- npm update ([1d4d49e](https://github.com/kantorge/yaffa/commit/1d4d49e012bcd360a4d1fb753d15fc1c725203c4))
- update Composer dependencies ([0b91ce2](https://github.com/kantorge/yaffa/commit/0b91ce272a2d4ddd720f30c40d27b46446cb3065))

### ✨ Features

- rework and extend the user settings page ([b62a682](https://github.com/kantorge/yaffa/commit/b62a68249dfba9002015ff54cf7a6ac57321ba60))

### 🐛 Bug Fixes

- add php-fpm restart to deployment script ([f172352](https://github.com/kantorge/yaffa/commit/f172352b0467d9033670c2648cf521c507af49b5))
- Chrome port setting for Dusk test ([f09aaed](https://github.com/kantorge/yaffa/commit/f09aaedae46cc470b75c2238993e128ba67ab21c))
- correctly apply filter for transaction search ([b8f3354](https://github.com/kantorge/yaffa/commit/b8f3354b5a31e8aa49b0fbffb84ccc99bf27d3f1))
- deployment script dependencies ([8ce5fe3](https://github.com/kantorge/yaffa/commit/8ce5fe39d2408af5aaca0acd277075dc35b04b78))
- Dusk test failing on specific dates ([a5df8ae](https://github.com/kantorge/yaffa/commit/a5df8ae8f61c50803ef98fe38b878d5f38be171b))
- errors reported by SonarCloud ([e5b7a48](https://github.com/kantorge/yaffa/commit/e5b7a488ceaa8206be402659dce89e1b894d5222))
- errors reported by SonarCloud ([58cee3d](https://github.com/kantorge/yaffa/commit/58cee3debb0be3dda6d932d046135501e1e50eb9))
- Laravel Dusk version issue ([d94ff3e](https://github.com/kantorge/yaffa/commit/d94ff3e31c06fffcc3066dd55571629123939d97))
- namespace of some test files ([de12e59](https://github.com/kantorge/yaffa/commit/de12e5960fd8df80959983cb20dadc78edf879b6))
- package.json & package-lock.json to reduce vulnerabilities ([d56c4da](https://github.com/kantorge/yaffa/commit/d56c4da108b5b8cecad372ff3a1ecfd940b3b643))
- package.json & package-lock.json to reduce vulnerabilities ([25b5e6b](https://github.com/kantorge/yaffa/commit/25b5e6b4db42d4d7f6283f6ee09db974461d60ea))
- recently failing Dusk test ([c1fa7ce](https://github.com/kantorge/yaffa/commit/c1fa7cec0af86ed27990cda3d6be1dca4391807b))
- recently failing Dusk test ([f3d060b](https://github.com/kantorge/yaffa/commit/f3d060b7363478f631f38b2717ed55e91b19f645))
- recently failing Dusk test ([0a81510](https://github.com/kantorge/yaffa/commit/0a815101518cfd9d1de3277285a167666fbc7566))
- recently failing Dusk test ([ca94e62](https://github.com/kantorge/yaffa/commit/ca94e625ac4f2d7ac06949c511e06f2b48c308c0))
- release-please-config package name ([234515c](https://github.com/kantorge/yaffa/commit/234515c72a9926801e926771659a10021cc95382))
- remove php-fpm reload from deployer ([65a3ccd](https://github.com/kantorge/yaffa/commit/65a3ccdb4c0857ee8c910be26372cdfcab698cad))
- result calculation for monthly waterfall summary ([8b4992b](https://github.com/kantorge/yaffa/commit/8b4992bd403d3ce82c9b5ee974743069d4c3ae93))
- upgrade @amcharts/amcharts4 from 4.10.38 to 4.10.39 ([371ad5f](https://github.com/kantorge/yaffa/commit/371ad5f2808cf9f3a82704425e49d0fcc208854a))
- upgrade axios from 1.7.4 to 1.7.5 ([f4cf66a](https://github.com/kantorge/yaffa/commit/f4cf66a4f829f181262d32852977aab3136fe424))
- upgrade datatables.net-bs5 from 2.0.3 to 2.0.4 ([c7ca86b](https://github.com/kantorge/yaffa/commit/c7ca86bb0dec6729d1abe36a3cac484a2fb8d617))
- upgrade datatables.net-bs5 from 2.0.7 to 2.0.8 ([55d7ac7](https://github.com/kantorge/yaffa/commit/55d7ac7f3eb6a545511e8d873e3d51a0e4aa83cb))
- upgrade datatables.net-bs5 from 2.1.3 to 2.1.4 ([#217](https://github.com/kantorge/yaffa/issues/217)) ([9fe08dd](https://github.com/kantorge/yaffa/commit/9fe08dd2542de3a8f073a612fd57b4af6106bef1))
- upgrade datatables.net-select-bs5 from 2.0.2 to 2.0.3 ([e1221cb](https://github.com/kantorge/yaffa/commit/e1221cbabb145a6c7cb1b7f71fda27e4df763f68))
- upgrade datatables.net-select-bs5 from 2.0.4 to 2.0.5 ([#215](https://github.com/kantorge/yaffa/issues/215)) ([5e0926c](https://github.com/kantorge/yaffa/commit/5e0926c9abe131d4207d8577e17663e2e6e29e78))
- upgrade mathjs from 12.4.1 to 12.4.2 ([4ee06a4](https://github.com/kantorge/yaffa/commit/4ee06a415821303e79667c72f9c20bc841293c68))
- upgrade mathjs from 12.4.2 to 12.4.3 ([ba15d84](https://github.com/kantorge/yaffa/commit/ba15d842eef8ef86b0d04a5c563dad6ecb3f5287))
- upgrade vue from 3.4.27 to 3.4.29 ([f6e60d0](https://github.com/kantorge/yaffa/commit/f6e60d0b94e0af2eff4797fbdd8c18dd2eff7084))
- upgrade vue from 3.4.29 to 3.4.30 ([1bb44cf](https://github.com/kantorge/yaffa/commit/1bb44cf39287cb1da66875cd5dcd72b1c8ab6831))
- upgrade vue from 3.4.30 to 3.4.31 ([9bf400a](https://github.com/kantorge/yaffa/commit/9bf400a956f132143f3d3a7c383c90ffd96088f2))
- upgrade vue from 3.4.35 to 3.4.36 ([150aa0c](https://github.com/kantorge/yaffa/commit/150aa0cbabee2d3f57196a49e567f6173f3191ba))
- upgrade vue from 3.4.36 to 3.4.37 ([bdecacd](https://github.com/kantorge/yaffa/commit/bdecacd2639a5b4a2fe8699db56007bb72ee1855))
- upgrade vue from 3.4.37 to 3.4.38 ([8b13e6b](https://github.com/kantorge/yaffa/commit/8b13e6b16b269e8219e71f792d8ea25628377ccb))
- upgrade webpack from 5.91.0 to 5.92.0 ([96e6ed1](https://github.com/kantorge/yaffa/commit/96e6ed14a7a087d44a10b65a9b221ead148f4094))
- upgrade webpack from 5.92.0 to 5.92.1 ([2b8b01d](https://github.com/kantorge/yaffa/commit/2b8b01dbb180ba62feab4cd464f7b6b8a8335f7d))
- workaround for Dusk-Chrome version issue ([3207e4e](https://github.com/kantorge/yaffa/commit/3207e4e1ff378158f57c505fbaa8975564ab7c94))

## [1.8.3](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.8.2...kantorge/yaffa-v1.8.3) (2024-08-05)

### 🐛 Bug Fixes

- remove php-fpm reload from deployer ([65a3ccd](https://github.com/kantorge/yaffa/commit/65a3ccdb4c0857ee8c910be26372cdfcab698cad))

## [1.8.2](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.8.1...kantorge/yaffa-v1.8.2) (2024-08-05)

### 🐛 Bug Fixes

- deployment script dependencies ([8ce5fe3](https://github.com/kantorge/yaffa/commit/8ce5fe39d2408af5aaca0acd277075dc35b04b78))

## [1.8.1](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.8.0...kantorge/yaffa-v1.8.1) (2024-08-05)

### 🛠️ Chores

- npm update ([43fb9ad](https://github.com/kantorge/yaffa/commit/43fb9ada8ab3bd830bf5657ffdd14c5bab5c7e72))

### 🐛 Bug Fixes

- add php-fpm restart to deployment script ([f172352](https://github.com/kantorge/yaffa/commit/f172352b0467d9033670c2648cf521c507af49b5))
- upgrade vue from 3.4.30 to 3.4.31 ([9bf400a](https://github.com/kantorge/yaffa/commit/9bf400a956f132143f3d3a7c383c90ffd96088f2))

## [1.8.0](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.7.4...kantorge/yaffa-v1.8.0) (2024-07-31)

### 🛠️ Chores

- **deps-dev:** bump ws in the npm_and_yarn group across 1 directory ([4f2d652](https://github.com/kantorge/yaffa/commit/4f2d652c928464359163fe94888cbfbc8cb673d2))

### ✨ Features

- rework and extend the user settings page ([b62a682](https://github.com/kantorge/yaffa/commit/b62a68249dfba9002015ff54cf7a6ac57321ba60))

### 🐛 Bug Fixes

- correctly apply filter for transaction search ([b8f3354](https://github.com/kantorge/yaffa/commit/b8f3354b5a31e8aa49b0fbffb84ccc99bf27d3f1))
- Dusk test failing on specific dates ([a5df8ae](https://github.com/kantorge/yaffa/commit/a5df8ae8f61c50803ef98fe38b878d5f38be171b))
- upgrade @amcharts/amcharts4 from 4.10.38 to 4.10.39 ([371ad5f](https://github.com/kantorge/yaffa/commit/371ad5f2808cf9f3a82704425e49d0fcc208854a))
- upgrade datatables.net-bs5 from 2.0.7 to 2.0.8 ([55d7ac7](https://github.com/kantorge/yaffa/commit/55d7ac7f3eb6a545511e8d873e3d51a0e4aa83cb))
- upgrade datatables.net-select-bs5 from 2.0.2 to 2.0.3 ([e1221cb](https://github.com/kantorge/yaffa/commit/e1221cbabb145a6c7cb1b7f71fda27e4df763f68))
- upgrade mathjs from 12.4.2 to 12.4.3 ([ba15d84](https://github.com/kantorge/yaffa/commit/ba15d842eef8ef86b0d04a5c563dad6ecb3f5287))
- upgrade vue from 3.4.27 to 3.4.29 ([f6e60d0](https://github.com/kantorge/yaffa/commit/f6e60d0b94e0af2eff4797fbdd8c18dd2eff7084))
- upgrade vue from 3.4.29 to 3.4.30 ([1bb44cf](https://github.com/kantorge/yaffa/commit/1bb44cf39287cb1da66875cd5dcd72b1c8ab6831))
- upgrade webpack from 5.91.0 to 5.92.0 ([96e6ed1](https://github.com/kantorge/yaffa/commit/96e6ed14a7a087d44a10b65a9b221ead148f4094))
- upgrade webpack from 5.92.0 to 5.92.1 ([2b8b01d](https://github.com/kantorge/yaffa/commit/2b8b01dbb180ba62feab4cd464f7b6b8a8335f7d))

## [1.7.4](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.7.3...kantorge/yaffa-v1.7.4) (2024-05-26)

### 🛠️ Chores

- npm update ([1d4d49e](https://github.com/kantorge/yaffa/commit/1d4d49e012bcd360a4d1fb753d15fc1c725203c4))

### 🐛 Bug Fixes

- result calculation for monthly waterfall summary ([8b4992b](https://github.com/kantorge/yaffa/commit/8b4992bd403d3ce82c9b5ee974743069d4c3ae93))
- upgrade datatables.net-bs5 from 2.0.3 to 2.0.4 ([c7ca86b](https://github.com/kantorge/yaffa/commit/c7ca86bb0dec6729d1abe36a3cac484a2fb8d617))
- upgrade mathjs from 12.4.1 to 12.4.2 ([4ee06a4](https://github.com/kantorge/yaffa/commit/4ee06a415821303e79667c72f9c20bc841293c68))

## [1.7.3](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.7.2...kantorge/yaffa-v1.7.3) (2024-05-07)

### 🛠️ Chores

- update Composer dependencies ([0b91ce2](https://github.com/kantorge/yaffa/commit/0b91ce272a2d4ddd720f30c40d27b46446cb3065))

### 🐛 Bug Fixes

- namespace of some test files ([de12e59](https://github.com/kantorge/yaffa/commit/de12e5960fd8df80959983cb20dadc78edf879b6))

## [1.7.2](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.7.1...kantorge/yaffa-v1.7.2) (2024-05-07)

### 🐛 Bug Fixes

- key path in private deploy script ([10574f8](https://github.com/kantorge/yaffa/commit/10574f824faa5041980e6776ad6e768a7e4b280f))
- store items for automatically recorded transaction ([50ccbe1](https://github.com/kantorge/yaffa/commit/50ccbe1968c41978acfcda6dbf8271d6a2df058f))
- upgrade datatables.net-select-bs5 from 2.0.0 to 2.0.1 ([c162d3c](https://github.com/kantorge/yaffa/commit/c162d3c89619f59c2059fde8b47b6e50443be200))
- upgrade vue from 3.4.21 to 3.4.22 ([7c6790f](https://github.com/kantorge/yaffa/commit/7c6790ff316c328f3e16b22e02cfad5fa9f981ed))

## [1.7.1](https://github.com/kantorge/yaffa/compare/kantorge/yaffa-v1.7.0...kantorge/yaffa-v1.7.1) (2024-04-25)

### 🐛 Bug Fixes

- key path in private deploy script ([05783cb](https://github.com/kantorge/yaffa/commit/05783cbea726eff721874319744c542017a1174b))
- undefined variable in Investment API ([adf56b9](https://github.com/kantorge/yaffa/commit/adf56b9e1e7b290ce126273ae0d9aebcdff15152))

## 1.7.0 (2024-04-23)

### 🛠️ Chores

- bump cache action version ([b230d7c](https://github.com/kantorge/yaffa/commit/b230d7cea99aefcc04970a3d4078c4630babe19d))
- composer update ([0711cf8](https://github.com/kantorge/yaffa/commit/0711cf8c4aa3a085d48e7d103a6e40a35173e5f5))
- **main:** release 1.1.0 ([c60c790](https://github.com/kantorge/yaffa/commit/c60c7903b9be75d0d315ad6cc4c88ffed42df915))
- **main:** release 1.1.1 ([ab4357d](https://github.com/kantorge/yaffa/commit/ab4357d6dc5f1af958fdaa208652297a9afe7a32))
- **main:** release 1.1.2 ([8cb5580](https://github.com/kantorge/yaffa/commit/8cb558043ff658bace5a346aa1e91b3a15e62c13))
- **main:** release 1.2.0 ([1f29af2](https://github.com/kantorge/yaffa/commit/1f29af2c0fe10bc057f76a0e7e758093ae5f9672))
- **main:** release 1.2.1 ([b1a3cb7](https://github.com/kantorge/yaffa/commit/b1a3cb7708f894588e9b94110e2ab198985bd2a5))
- **main:** release 1.2.2 ([362dd99](https://github.com/kantorge/yaffa/commit/362dd998b9a553267905bbe9813568383f52c5a6))
- **main:** release 1.3.0 ([94ceff2](https://github.com/kantorge/yaffa/commit/94ceff2e5c411894d9c075022e6d1df811ca5b7e))
- **main:** release 1.4.0 ([60da6db](https://github.com/kantorge/yaffa/commit/60da6db4a94cffd10c4279b06260406ee1184bb2))
- **main:** release 1.5.0 ([e1feec9](https://github.com/kantorge/yaffa/commit/e1feec95a4394af3ebba9849389a67b60029a1b0))
- **main:** release 1.5.1 ([197aebb](https://github.com/kantorge/yaffa/commit/197aebb72ca722ba8e02bf4b1434ac48b744d8f7))
- **main:** release 1.6.0 ([dee2f26](https://github.com/kantorge/yaffa/commit/dee2f26cd2deb93cca398e34110a5e1a292e7b14))
- **main:** release 1.6.1 ([7b4d584](https://github.com/kantorge/yaffa/commit/7b4d584eecfb1803cce75d8c3f1127575e9b3c60))
- minor code cleanups ([79dc4e0](https://github.com/kantorge/yaffa/commit/79dc4e0fc086da498e6a826d291764390267725d))
- remove unused Qodana config ([3cfab5e](https://github.com/kantorge/yaffa/commit/3cfab5eb3f5611af102a387094132ad837cff4da))
- update tar package ([5340ec9](https://github.com/kantorge/yaffa/commit/5340ec98106653204fd206aac24e42278e00f42e))

### 🎡 Continuous Integration

- link release and private deployment workflows ([8e4369f](https://github.com/kantorge/yaffa/commit/8e4369f795b7bdaa4163e8a243d84844e88c1d16))

### ✨ Features

- account filter on the budget report ([b98b329](https://github.com/kantorge/yaffa/commit/b98b329360fe4a3f36a967cf0f508ff8b217508d))
- add quick bar ([#167](https://github.com/kantorge/yaffa/issues/167)) ([559c727](https://github.com/kantorge/yaffa/commit/559c72722904f75cefec90c7afb440e56f73afa4))
- amount color coding on the account view ([52a7421](https://github.com/kantorge/yaffa/commit/52a742172e302f56ad92c16049b317f0e6cf1208))
- command to recalculate transaction cached data ([d3d2c42](https://github.com/kantorge/yaffa/commit/d3d2c42112f1c6ce568db8cecc77c704a989d8a0))
- convert in-page notifications to toast ([8086ba3](https://github.com/kantorge/yaffa/commit/8086ba32da26abd9c442e491e2c411fa10603242))
- enable pasting into math input fields ([102238f](https://github.com/kantorge/yaffa/commit/102238ff19184d3fd3cccf0760926a3238bab71c))
- option to manually trigger account summary calculation ([e5baf62](https://github.com/kantorge/yaffa/commit/e5baf62ee218c031c31375681c1beaa97d241a86))
- redesign the schedules report view and add basic onboarding tour ([4a87fc1](https://github.com/kantorge/yaffa/commit/4a87fc1f1ddcdf938fcdda8e3a47ac749bb14d7d))

### 🐛 Bug Fixes

- account balance handling ([8f1f301](https://github.com/kantorge/yaffa/commit/8f1f301223cee6f37e3c6057d10a373db5ce5e94))
- add canonical tag to auth pages for the sandbox ([bb5dcf8](https://github.com/kantorge/yaffa/commit/bb5dcf866189e180c3fb1542e0518a1d7d51c6fd))
- amount value on account detail view ([79ab918](https://github.com/kantorge/yaffa/commit/79ab918e1ff0561c7c3b7d6a7b178455475547b3))
- budget calculation for specific schedule intervals ([8eaed0f](https://github.com/kantorge/yaffa/commit/8eaed0f6b7be86902da71067577e68cd11712a5f))
- budget chart layout ([ccc8ae0](https://github.com/kantorge/yaffa/commit/ccc8ae06fa2d5eeca22cf5b60c2409c2c389fb90))
- build app.js ([782cc4b](https://github.com/kantorge/yaffa/commit/782cc4b613137b9bedec0b0cfd1dca8ef67a1381))
- code cleanup ([aab4253](https://github.com/kantorge/yaffa/commit/aab425364595210826c4a6cb7aaf6071060e0a56))
- currency rate cache ([d640cd6](https://github.com/kantorge/yaffa/commit/d640cd6e8d4f7023f51133ca9aa3c18451252222))
- date calculation on the payee list ([5ceef9f](https://github.com/kantorge/yaffa/commit/5ceef9fa3f399718350724a326c4fe4e56f6bb9e))
- incorrectly used DataTables state save for investments ([dbfda19](https://github.com/kantorge/yaffa/commit/dbfda1908511a052096b1e482030f766ea0b4b89))
- investment calculation for account monthly summary ([1f1f1c1](https://github.com/kantorge/yaffa/commit/1f1f1c12eee45e4a87478d270111b5441250ac9c))
- manually add commands to kernel ([eaa2690](https://github.com/kantorge/yaffa/commit/eaa2690ac319866d482f20ee5a027a0fedb3fdc9))
- minor code cleanup ([ec58e9c](https://github.com/kantorge/yaffa/commit/ec58e9cdd5f5192868c33f48718cd56f24e7bca0))
- non-required schedule dates ([8f35b1c](https://github.com/kantorge/yaffa/commit/8f35b1c58fb14f86991ff46097a227252b0fda1a))
- onboarding tour button trigger ([c7ec108](https://github.com/kantorge/yaffa/commit/c7ec10837021759ec0ecb4cd39e0d23c4b4ae0b7))
- release please configuration ([afe9d4c](https://github.com/kantorge/yaffa/commit/afe9d4ce766c591b2b33a41acfcef5c6189a903b))
- remove unused DataTables scroller reference ([4904959](https://github.com/kantorge/yaffa/commit/490495970e8e9e7b3d9b260fdd2510bce4f98432))
- risky unit test ([a10e244](https://github.com/kantorge/yaffa/commit/a10e244523d1dce15079eba72c8b0b22df684d2b))
- show account view bugs ([ee5567c](https://github.com/kantorge/yaffa/commit/ee5567c2e4504718917386714cadb713aaf6926a))
- show investment view ([f3d8a93](https://github.com/kantorge/yaffa/commit/f3d8a935dd1ead75b28cc902d85b9ea2e82fda85))
- table header on budget report ([48c3031](https://github.com/kantorge/yaffa/commit/48c3031229f7e08e4b73edc4e9c9791df506863c))
- transaction cache calculation in migration ([c098bd5](https://github.com/kantorge/yaffa/commit/c098bd5d12e33bf0189cd13da580e948acfcd619))
- transaction delete behavior on budget report ([b9cd90f](https://github.com/kantorge/yaffa/commit/b9cd90f5d99763e7566f52fbe8c7fbb07af944e0))
- unify deploy with release ([1753999](https://github.com/kantorge/yaffa/commit/17539990197cf1ebd475d8e9f1349b34db33df26))
- unrelated fixes and refactoring ([75122d1](https://github.com/kantorge/yaffa/commit/75122d1b2bcfdcef31090430b8ec29b983f17557))
- update GitHub action version for artifact sharing ([9e91959](https://github.com/kantorge/yaffa/commit/9e919599bda5f14c9c532ea99e6ca313009bac2b))
- upgrade axios from 1.6.7 to 1.6.8 ([f2da011](https://github.com/kantorge/yaffa/commit/f2da0112527cb97890888843e33865eecf2743db))
- upgrade datatables.net-responsive-bs5 from 3.0.0 to 3.0.1 ([#170](https://github.com/kantorge/yaffa/issues/170)) ([6ab9b1e](https://github.com/kantorge/yaffa/commit/6ab9b1e71f78c4277b9512204806be6bfde5180c))
- upgrade webpack from 5.90.3 to 5.91.0 ([#171](https://github.com/kantorge/yaffa/issues/171)) ([6cc8cdd](https://github.com/kantorge/yaffa/commit/6cc8cdd0ebb5f0f4ba0243893eec714d09ad80f8))
- various code cleanups ([7f9974f](https://github.com/kantorge/yaffa/commit/7f9974fa32d227da4d1f5809583c4797ba75cbbd))
- various code cleanups ([25a22d8](https://github.com/kantorge/yaffa/commit/25a22d8c3d9a1fff882db35acf2e67694e4d60eb))

### 🔨 Code Refactoring

- category form request rules ([8051c29](https://github.com/kantorge/yaffa/commit/8051c290f02c6cb64ee1355bd0b399b2c2f7206f))
- removed some code duplications ([f9a8fbc](https://github.com/kantorge/yaffa/commit/f9a8fbcccd39c3d3ca7cd46bdfa1d943942dcfd6))
- simplify investment show calculations ([c051414](https://github.com/kantorge/yaffa/commit/c05141420b99f84b33d1e3cae872853b9a45a4d4))
- simplify the transaction operator handling ([#151](https://github.com/kantorge/yaffa/issues/151)) ([33ae30a](https://github.com/kantorge/yaffa/commit/33ae30a3b7fa2f14ed141f122cc48720b4664702))
- unify FormRequest string length handling ([9946721](https://github.com/kantorge/yaffa/commit/9946721b52a5242b40faed60d82a03a346d7676d))

### 🧪 Tests

- fix controller API folder name ([1fa127a](https://github.com/kantorge/yaffa/commit/1fa127ac2ec7ce9944509292be352f011077dc85))

## [1.6.1](https://github.com/kantorge/yaffa/compare/v1.6.0...v1.6.1) (2024-04-17)

### Bug Fixes

- budget chart layout ([ccc8ae0](https://github.com/kantorge/yaffa/commit/ccc8ae06fa2d5eeca22cf5b60c2409c2c389fb90))
- risky unit test ([a10e244](https://github.com/kantorge/yaffa/commit/a10e244523d1dce15079eba72c8b0b22df684d2b))
- upgrade axios from 1.6.7 to 1.6.8 ([f2da011](https://github.com/kantorge/yaffa/commit/f2da0112527cb97890888843e33865eecf2743db))
- upgrade datatables.net-responsive-bs5 from 3.0.0 to 3.0.1 ([#170](https://github.com/kantorge/yaffa/issues/170)) ([6ab9b1e](https://github.com/kantorge/yaffa/commit/6ab9b1e71f78c4277b9512204806be6bfde5180c))
- upgrade webpack from 5.90.3 to 5.91.0 ([#171](https://github.com/kantorge/yaffa/issues/171)) ([6cc8cdd](https://github.com/kantorge/yaffa/commit/6cc8cdd0ebb5f0f4ba0243893eec714d09ad80f8))

### Miscellaneous Chores

- bump cache action version ([b230d7c](https://github.com/kantorge/yaffa/commit/b230d7cea99aefcc04970a3d4078c4630babe19d))
- composer update ([0711cf8](https://github.com/kantorge/yaffa/commit/0711cf8c4aa3a085d48e7d103a6e40a35173e5f5))
- minor code cleanups ([79dc4e0](https://github.com/kantorge/yaffa/commit/79dc4e0fc086da498e6a826d291764390267725d))

## [1.6.0](https://github.com/kantorge/yaffa/compare/v1.5.1...v1.6.0) (2024-04-14)

### Features

- add quick bar ([#167](https://github.com/kantorge/yaffa/issues/167)) ([559c727](https://github.com/kantorge/yaffa/commit/559c72722904f75cefec90c7afb440e56f73afa4))

### Bug Fixes

- incorrectly used DataTables state save for investments ([dbfda19](https://github.com/kantorge/yaffa/commit/dbfda1908511a052096b1e482030f766ea0b4b89))

### Miscellaneous Chores

- update tar package ([5340ec9](https://github.com/kantorge/yaffa/commit/5340ec98106653204fd206aac24e42278e00f42e))

## [1.5.1](https://github.com/kantorge/yaffa/compare/v1.5.0...v1.5.1) (2024-04-07)

### Bug Fixes

- account balance handling ([8f1f301](https://github.com/kantorge/yaffa/commit/8f1f301223cee6f37e3c6057d10a373db5ce5e94))
- add canonical tag to auth pages for the sandbox ([bb5dcf8](https://github.com/kantorge/yaffa/commit/bb5dcf866189e180c3fb1542e0518a1d7d51c6fd))
- date calculation on the payee list ([5ceef9f](https://github.com/kantorge/yaffa/commit/5ceef9fa3f399718350724a326c4fe4e56f6bb9e))

## [1.5.0](https://github.com/kantorge/yaffa/compare/v1.4.0...v1.5.0) (2024-04-04)

### Features

- command to recalculate transaction cached data ([d3d2c42](https://github.com/kantorge/yaffa/commit/d3d2c42112f1c6ce568db8cecc77c704a989d8a0))

### Bug Fixes

- onboarding tour button trigger ([c7ec108](https://github.com/kantorge/yaffa/commit/c7ec10837021759ec0ecb4cd39e0d23c4b4ae0b7))

## [1.4.0](https://github.com/kantorge/yaffa/compare/v1.3.0...v1.4.0) (2024-04-04)

### Features

- amount color coding on the account view ([52a7421](https://github.com/kantorge/yaffa/commit/52a742172e302f56ad92c16049b317f0e6cf1208))
- convert in-page notifications to toast ([8086ba3](https://github.com/kantorge/yaffa/commit/8086ba32da26abd9c442e491e2c411fa10603242))
- enable pasting into math input fields ([102238f](https://github.com/kantorge/yaffa/commit/102238ff19184d3fd3cccf0760926a3238bab71c))
- redesign the schedules report view and add basic onboarding tour ([4a87fc1](https://github.com/kantorge/yaffa/commit/4a87fc1f1ddcdf938fcdda8e3a47ac749bb14d7d))

### Bug Fixes

- amount value on account detail view ([79ab918](https://github.com/kantorge/yaffa/commit/79ab918e1ff0561c7c3b7d6a7b178455475547b3))
- code cleanup ([aab4253](https://github.com/kantorge/yaffa/commit/aab425364595210826c4a6cb7aaf6071060e0a56))
- minor code cleanup ([ec58e9c](https://github.com/kantorge/yaffa/commit/ec58e9cdd5f5192868c33f48718cd56f24e7bca0))
- remove unused DataTables scroller reference ([4904959](https://github.com/kantorge/yaffa/commit/490495970e8e9e7b3d9b260fdd2510bce4f98432))
- unrelated fixes and refactoring ([75122d1](https://github.com/kantorge/yaffa/commit/75122d1b2bcfdcef31090430b8ec29b983f17557))

### Miscellaneous Chores

- remove unused Qodana config ([3cfab5e](https://github.com/kantorge/yaffa/commit/3cfab5eb3f5611af102a387094132ad837cff4da))

## [1.3.0](https://github.com/kantorge/yaffa/compare/v1.2.2...v1.3.0) (2024-03-17)

### Features

- option to manually trigger account summary calculation ([e5baf62](https://github.com/kantorge/yaffa/commit/e5baf62ee218c031c31375681c1beaa97d241a86))

### Bug Fixes

- budget calculation for specific schedule intervals ([8eaed0f](https://github.com/kantorge/yaffa/commit/8eaed0f6b7be86902da71067577e68cd11712a5f))
- manually add commands to kernel ([eaa2690](https://github.com/kantorge/yaffa/commit/eaa2690ac319866d482f20ee5a027a0fedb3fdc9))
- show investment view ([f3d8a93](https://github.com/kantorge/yaffa/commit/f3d8a935dd1ead75b28cc902d85b9ea2e82fda85))
- transaction delete behavior on budget report ([b9cd90f](https://github.com/kantorge/yaffa/commit/b9cd90f5d99763e7566f52fbe8c7fbb07af944e0))

## [1.2.2](https://github.com/kantorge/yaffa/compare/v1.2.1...v1.2.2) (2024-03-12)

### Bug Fixes

- non-required schedule dates ([8f35b1c](https://github.com/kantorge/yaffa/commit/8f35b1c58fb14f86991ff46097a227252b0fda1a))
- table header on budget report ([48c3031](https://github.com/kantorge/yaffa/commit/48c3031229f7e08e4b73edc4e9c9791df506863c))

## [1.2.1](https://github.com/kantorge/yaffa/compare/v1.2.0...v1.2.1) (2024-03-12)

### Bug Fixes

- build app.js ([782cc4b](https://github.com/kantorge/yaffa/commit/782cc4b613137b9bedec0b0cfd1dca8ef67a1381))

## [1.2.0](https://github.com/kantorge/yaffa/compare/v1.1.2...v1.2.0) (2024-03-12)

### Features

- account filter on the budget report ([b98b329](https://github.com/kantorge/yaffa/commit/b98b329360fe4a3f36a967cf0f508ff8b217508d))

## [1.1.2](https://github.com/kantorge/yaffa/compare/v1.1.1...v1.1.2) (2024-03-08)

### Bug Fixes

- currency rate cache ([d640cd6](https://github.com/kantorge/yaffa/commit/d640cd6e8d4f7023f51133ca9aa3c18451252222))

## [1.1.1](https://github.com/kantorge/yaffa/compare/v1.1.0...v1.1.1) (2024-03-07)

### Bug Fixes

- investment calculation for account monthly summary ([1f1f1c1](https://github.com/kantorge/yaffa/commit/1f1f1c12eee45e4a87478d270111b5441250ac9c))
- show account view bugs ([ee5567c](https://github.com/kantorge/yaffa/commit/ee5567c2e4504718917386714cadb713aaf6926a))
- transaction cache calculation in migration ([c098bd5](https://github.com/kantorge/yaffa/commit/c098bd5d12e33bf0189cd13da580e948acfcd619))

## [1.1.0](https://github.com/kantorge/yaffa/compare/v1.0.2...v1.1.0) (2024-03-03)

### Features

- change the active status of tags from the index view ([f704a57](https://github.com/kantorge/yaffa/commit/f704a57fcf8d4180c4b28a456f1b799a18288467))

### Bug Fixes

- code smells and other issues ([6b66262](https://github.com/kantorge/yaffa/commit/6b66262bcfd453fe293fcc1705c026e3646a3262))

## [1.0.2](https://github.com/kantorge/yaffa/compare/v1.0.1...v1.0.2) (2024-03-03)

### Bug Fixes

- migration update to direct DB query ([22ebd4a](https://github.com/kantorge/yaffa/commit/22ebd4a256ed1deeaba47fd1ed3191e5bdce97c6))

## [1.0.1](https://github.com/kantorge/yaffa/compare/v1.0.0...v1.0.1) (2024-03-03)

### Bug Fixes

- migration update to chunks ([e63ee08](https://github.com/kantorge/yaffa/commit/e63ee081c1d2a4c18ff33d3e4bbbf40574c465d5))

## [1.0.0](https://github.com/kantorge/yaffa/compare/v0.5.1...v1.0.0) (2024-03-03)

### ⚠ BREAKING CHANGES

- The application relies on scheduled and ad-hoc jobs. Earlier these were only convenience features.
- Increase the minimum PHP version required

### Feature

- account summaries ([#145](https://github.com/kantorge/yaffa/issues/145)) ([c129a6c](https://github.com/kantorge/yaffa/commit/c129a6c28cb335fae40fb1f22fa5962bb565199e))

### Bug Fixes

- adjust automated testing workflow ([299f83e](https://github.com/kantorge/yaffa/commit/299f83ea0c881dda8b16017297f23a39fbe38f80))
- code smells and other issues ([12ad61e](https://github.com/kantorge/yaffa/commit/12ad61e93f140d33d673baeccab3f8d74a9d4923))
- code smells and other issues ([7f02185](https://github.com/kantorge/yaffa/commit/7f021855c83cf8766bd3357c64aed20d22d192e3))
- currency in account view ([50b9409](https://github.com/kantorge/yaffa/commit/50b9409fa66aae69caf2a4c9d9c7d3bef7d8e04a))
- phpunit.xml coverage ([7ba32bd](https://github.com/kantorge/yaffa/commit/7ba32bd65e0c958c546bc6895ae190d9ef31f80c))
- remove code duplication from test strings ([8ac690f](https://github.com/kantorge/yaffa/commit/8ac690fa5f9117afa16768c70c5c916f9c07a68c))
- upgrade vue from 3.3.11 to 3.3.12 ([e2137d4](https://github.com/kantorge/yaffa/commit/e2137d4a64c95637821d071556db9592e327c97d))
- upgrade vue from 3.3.12 to 3.3.13 ([c5d7ef2](https://github.com/kantorge/yaffa/commit/c5d7ef22ef64fd29dafc1aac3cb0fe9ed079bce6))

### Miscellaneous Chores

- composer update ([f4017a7](https://github.com/kantorge/yaffa/commit/f4017a7bc62635ba1f45b2d295ba2e706ef6feff))
- pint updates ([4548758](https://github.com/kantorge/yaffa/commit/454875865c3b3f492c0102a2959bdb610f512e8b))
- update NPM packages ([16d9285](https://github.com/kantorge/yaffa/commit/16d9285821b0435548220b7638959bbd1c9043ca))
- update NPM packages ([4e0d2b6](https://github.com/kantorge/yaffa/commit/4e0d2b6acd10df7c08fb3cbe9e77c3d9698b479d))
- upgrade Laravel to version 10 ([0267367](https://github.com/kantorge/yaffa/commit/026736716deed206045d32b862113763adfcdba4))
- upgrade minimum PHP version to 8.3 ([1d96b5d](https://github.com/kantorge/yaffa/commit/1d96b5d170668898cd2187084885591cd91e10d1))

## [0.5.1](https://github.com/kantorge/yaffa/compare/v0.5.0...v0.5.1) (2024-01-05)

### Bug Fixes

- currency tests ([bbc82a0](https://github.com/kantorge/yaffa/commit/bbc82a02db92d851be91281b3362c85047c1b367))
- default date on transaction forms ([511b399](https://github.com/kantorge/yaffa/commit/511b3998696a32a4189f759671dc89452a0a1cbe))
- package.json & package-lock.json to reduce vulnerabilities ([71dca32](https://github.com/kantorge/yaffa/commit/71dca3269a72062583ece0b5270f79fc06e60624))
- swap currency exchange rate provider ([990155e](https://github.com/kantorge/yaffa/commit/990155eb13fa8784dcaef11f223fa0f03fcf547d))
- upgrade vue from 3.3.10 to 3.3.11 ([1bdc127](https://github.com/kantorge/yaffa/commit/1bdc127905d9d50b89c5bf92ae7719354a4e3115))

### Miscellaneous Chores

- minor code cleanup ([c9a7f5e](https://github.com/kantorge/yaffa/commit/c9a7f5e620bff7bc0203b89dab8d6b2d0329122d))

## [0.5.0](https://github.com/kantorge/yaffa/compare/v0.4.0...v0.5.0) (2023-12-27)

### Features

- Sandbox-specific, optional components ([ff9cadd](https://github.com/kantorge/yaffa/commit/ff9cadd4301eefedbea9925e6d92e95ddee4e152))

### Bug Fixes

- add missing values to the .env.example files ([806764c](https://github.com/kantorge/yaffa/commit/806764c52383419b86b140062e99a41d46016720))
- upgrade vue from 3.3.9 to 3.3.10 ([72bb91a](https://github.com/kantorge/yaffa/commit/72bb91a6e949ff4594fc8d1760474bf286822c89))

### Miscellaneous Chores

- remove (mostly) unused GTM references ([ed4adc5](https://github.com/kantorge/yaffa/commit/ed4adc5626d5a0532179d6aded077cc887f15041))

## [0.4.0](https://github.com/kantorge/yaffa/compare/v0.3.2...v0.4.0) (2023-12-23)

### Features

- restructure received email view ([32e17b9](https://github.com/kantorge/yaffa/commit/32e17b9ee9d6031d48553f8aac4a16c01a0b502c))
- user verification is configurable via environment variable ([9b7a79e](https://github.com/kantorge/yaffa/commit/9b7a79e0687cccfe3e994ebfd2b0b8b89c4dbcc4))

## [0.3.2](https://github.com/kantorge/yaffa/compare/v0.3.1...v0.3.2) (2023-12-21)

### Bug Fixes

- account for missing date ([1c43c6a](https://github.com/kantorge/yaffa/commit/1c43c6a056642a46704db8bd46ac41bc843ad10d))
- disable Telescope by default ([4db1078](https://github.com/kantorge/yaffa/commit/4db10787ad2d81ae075976025ae1510bfd3dca0b))
- NPM build ([a5f412d](https://github.com/kantorge/yaffa/commit/a5f412dc59e5988e666d6d9812308c8f940d84b7))
- setup incoming mail listener only if email address is provided ([723618b](https://github.com/kantorge/yaffa/commit/723618ba88dde5f2f50140e1845afaeff4f6697d))
- upgrade @fortawesome/fontawesome-free from 6.4.2 to 6.5.0 ([8d6d70b](https://github.com/kantorge/yaffa/commit/8d6d70b5be4b0c083eeeb59943e11619e0accb7b))
- upgrade @fortawesome/free-brands-svg-icons from 6.4.2 to 6.5.0 ([110ec70](https://github.com/kantorge/yaffa/commit/110ec700a5bff9251e63c0a9fb83c48237f37380))
- upgrade vue from 3.3.8 to 3.3.9 ([4f3cb47](https://github.com/kantorge/yaffa/commit/4f3cb47b84666f6b697de1a5920295140ebdaaa2))

## [0.3.1](https://github.com/kantorge/yaffa/compare/v0.3.0...v0.3.1) (2023-12-09)

### Bug Fixes

- add NPM build to Dusk testing workflow ([c447a14](https://github.com/kantorge/yaffa/commit/c447a1443d0938573f6c03cfc58acc36ef59669b))
- alpha vantage endpoint ([ebcb8eb](https://github.com/kantorge/yaffa/commit/ebcb8ebce6c3e5055365a30f12a8f765df790abb))
- DataTables styling restructured ([5a4b806](https://github.com/kantorge/yaffa/commit/5a4b8060eaec154d99f61f73ab9b423d3f182750))
- schedule calendar display ([0ade790](https://github.com/kantorge/yaffa/commit/0ade790ec6017decae1a4dc7a42e2cc858e51d4f))
- search box placeholder color ([dcb49a2](https://github.com/kantorge/yaffa/commit/dcb49a266ce2970da0d2d2b4e4fe55440b6224c4))
- upgrade axios from 1.6.1 to 1.6.2 ([e21b209](https://github.com/kantorge/yaffa/commit/e21b2094d0fe53d427e7e071cc6f42aec2ec1c33))

### Miscellaneous Chores

- bump resolve-url-loader to version 5 ([7eb5c25](https://github.com/kantorge/yaffa/commit/7eb5c25a397dbb45f0c6100674b40aaae487a2a6))

## [0.3.0](https://github.com/kantorge/yaffa/compare/v0.2.2...v0.3.0) (2023-11-27)

### Features

- Add option to use Sentry for Laravel ([592fae5](https://github.com/kantorge/yaffa/commit/592fae57d9e0e22cf6bf76bb03fb7fccfac206cd))

### Bug Fixes

- accounts are not mandatory for standard transaction to support budgets ([4c2340f](https://github.com/kantorge/yaffa/commit/4c2340f544c5b47e575d9132f2bc89c0f894e281))

## [0.2.2](https://github.com/kantorge/yaffa/compare/v0.2.1...v0.2.2) (2023-11-26)

### Bug Fixes

- AI-related email formatting ([#107](https://github.com/kantorge/yaffa/issues/107)) ([47daadf](https://github.com/kantorge/yaffa/commit/47daadf67fb8c98c0065bdc4d4ee32bdb29e7089))
- quick fixes to broken CSV import page ([2896b0b](https://github.com/kantorge/yaffa/commit/2896b0b0a7b4672569d00e1263c8ca144eba1e32))

## [0.2.1](https://github.com/kantorge/yaffa/compare/v0.2.0...v0.2.1) (2023-11-10)

### Miscellaneous Chores

- npm update ([cdc7666](https://github.com/kantorge/yaffa/commit/cdc76661e774d346e154dc2096765b4595376cea))

## [0.2.0](https://github.com/kantorge/yaffa/compare/v0.1.1...v0.2.0) (2023-11-09)

### Features

- update the OpenAI model used for mail processing ([1f859a1](https://github.com/kantorge/yaffa/commit/1f859a19a584cccb14c9ffae1ce7acffa8d1dff9))

## [0.1.1](https://github.com/kantorge/yaffa/compare/v0.1.0...v0.1.1) (2023-11-03)

### Bug Fixes

- bump version number for latest changes ([33d189f](https://github.com/kantorge/yaffa/commit/33d189f975da60c30069b68541ed354321777505))
- editing a transfer with different currencies gets loaded with correct amounts ([3171c1d](https://github.com/kantorge/yaffa/commit/3171c1dc85a7f62e364c70c881286b35b3196041))
- read the app version from config.json instead of a config file ([5837f6d](https://github.com/kantorge/yaffa/commit/5837f6dc761a474c2c06cfa6f153f5bb481b755c))
- release-please action settings ([35bcd26](https://github.com/kantorge/yaffa/commit/35bcd264dfef55b08c8b97eb5458bf8287353995))
- transaction item and tag reference cascade rule ([0ee0343](https://github.com/kantorge/yaffa/commit/0ee0343416c2fec070988182c9ae5308462ae43f))
- transfers have no items ([4b7de50](https://github.com/kantorge/yaffa/commit/4b7de50fef1fb22474c5018d91bd5ba94182f290))

### Miscellaneous Chores

- **develop:** release 1.0.0 ([638eb29](https://github.com/kantorge/yaffa/commit/638eb29c9aefd51ab921008aba49a438d738f6dc))

## 0.1.0 (2023-10-29)

### Features

- app version added to the footer ([c715a49](https://github.com/kantorge/yaffa/commit/c715a49486616d684161f5440ceb9b3936c13cb9))

### Bug Fixes

- package.json & package-lock.json to reduce vulnerabilities ([3922be5](https://github.com/kantorge/yaffa/commit/3922be54044187c059ca08cbff505b2e02f0082e))
- risky Dusk test for investments ([defd5d3](https://github.com/kantorge/yaffa/commit/defd5d319cb454fde94962ba42eddef818852879))
- risky payee test ([0be4b1d](https://github.com/kantorge/yaffa/commit/0be4b1d256ecb841c5c14431ba3b9093c7a13467))
- Security upgrade axios from 1.5.1 to 1.6.0 ([d52de3d](https://github.com/kantorge/yaffa/commit/d52de3dae8506eb9806bc2ba45c2687d27c692f2))
- upgrade @amcharts/amcharts4 from 4.10.24 to 4.10.25 ([99cb5f5](https://github.com/kantorge/yaffa/commit/99cb5f51771693e7a4cb247373396bf04c4d133d))
- upgrade axios from 0.21.4 to 0.27.2 ([66e3122](https://github.com/kantorge/yaffa/commit/66e3122d5171ebefa91e3c16531739867a4e5dfe))
- upgrade datatables.net from 1.11.5 to 1.12.1 ([8833026](https://github.com/kantorge/yaffa/commit/8833026313ad53b7474257f96412232003baa64e))
- upgrade datatables.net-bs from 1.11.5 to 1.12.1 ([1647dfd](https://github.com/kantorge/yaffa/commit/1647dfd7431a4baefd2fdfea048d8b516bb00d34))
- upgrade datatables.net-bs from 1.12.1 to 1.13.1 ([b6595b1](https://github.com/kantorge/yaffa/commit/b6595b12d7c322df991b6a529a860aa48117c7df))
- upgrade overlayscrollbars from 1.13.1 to 1.13.2 ([942c7ec](https://github.com/kantorge/yaffa/commit/942c7ec75da5a7232c1ea31612fbf3f1fb05ba8b))
- upgrade overlayscrollbars from 1.13.2 to 1.13.3 ([f541e3c](https://github.com/kantorge/yaffa/commit/f541e3c84fe30da371ae45805659f018b64cf026))
- upgrade rrule from 2.6.9 to 2.7.0 ([e861cc2](https://github.com/kantorge/yaffa/commit/e861cc232bac3972f011df003917c3e6f5a34423))
- upgrade rrule from 2.7.0 to 2.7.1 ([f8a42c9](https://github.com/kantorge/yaffa/commit/f8a42c98fb7cbf1adb94e220d4109588f75cd9bc))
- upgrade vanillajs-datepicker from 1.3.3 to 1.3.4 ([cd4982d](https://github.com/kantorge/yaffa/commit/cd4982d0100a6f101d21999d527e2e0c77aa3691))

### Miscellaneous Chores

- NPM update ([5bc123e](https://github.com/kantorge/yaffa/commit/5bc123e38732a10e6dd1ce0abe114efbc4fd907f))

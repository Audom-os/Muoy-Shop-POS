# Muoy Shop — ប្រព័ន្ធគ្រប់គ្រងហាង និង Website

Laravel 13 (API) + Vue 3 + Tailwind CSS 4។

- **Website អតិថិជន** `/` — មើលទំនិញ តម្លៃ ប្រភេទ ស្វែងរក ហើយកុម្ម៉ង់តាម Telegram ឬទូរស័ព្ទ
- **គ្រប់គ្រងហាង** `/admin` — POS (`/admin/pos`) ការលក់ វិក្កយបត្រ ទំនិញ ស្តុក អតិថិជន របាយការណ៍ ការកំណត់

## បើកប្រើ

```sh
php artisan serve
```

បើក http://localhost:8000 (Website) ឬ http://localhost:8000/admin (គ្រប់គ្រង)។

គណនីដំបូងបង្កើតដោយ `php artisan migrate --seed`៖ អ៊ីមែល និងពាក្យសម្ងាត់ (ចៃដន្យ) បង្ហាញក្នុង terminal ម្ដងគត់។ **សូមប្ដូរវានៅ «ការកំណត់»។**

## អ្នកប្រើប្រាស់

ម្ចាស់ហាងបង្កើតគណនីនៅ Admin → «អ្នកប្រើប្រាស់»។

- **ម្ចាស់ហាង** — ប្រើបានទាំងអស់
- **អ្នកលក់** — លក់តាម POS មើលការលក់ ទទួលប្រាក់ បន្ថែមអតិថិជន និងប្ដូរពាក្យសម្ងាត់ខ្លួនឯង។ មុខងារផ្សេងទៀត ម្ចាស់ហាងធីកឱ្យតាមគណនីនីមួយៗ

## សំខាន់៖ កុំលុប Database

Database ឥឡូវមានទំនិញពិត។ **កុំរត់ `php artisan migrate:fresh` ឬ `DemoSeeder`** លើម៉ាស៊ីននេះ ព្រោះវាលុបទំនិញ ឬបន្ថែមទិន្នន័យគំរូ។

## ទិន្នន័យពីហាងចាស់ (Zobaze)

ទំនិញ តម្លៃ ស្តុក និងរូបភាព បាននាំចូលពី `muoyshop.zobaze.shop` នៅថ្ងៃ 2026-12-29។

- យកតែទំនិញថ្មីដែលបន្ថែមលើ Zobaze ក្រោយមក៖ `php artisan shop:import-zobaze`
  ចូលហាង online (Git Bash)៖ `DB_CONNECTION=tidb UPLOADS_DRIVER=database php artisan shop:import-zobaze`។ ទំនិញដែលមានរួច មិនត្រូវបានកែទេ។
- យកទំនិញថ្មី និងកែតម្លៃ + ស្តុកឱ្យដូច Zobaze៖ `php artisan shop:import-zobaze --update`
  ប្រើវាតែម្ដងគត់ នៅថ្ងៃឈប់ប្រើ Zobaze។ បើបានលក់តាម POS នេះរួចហើយ វានឹងសរសេរជាន់លើស្តុកត្រឹមត្រូវ។
- រូបភាពទំហំដើមទុកនៅ `storage/app/zobaze/originals`។ Website ប្រើរូបបង្រួមក្នុង `public/uploads/products`។
- Database មុននាំចូល (មានទិន្នន័យគំរូ)៖ `storage/app/backups/before-zobaze-2026-12-29.sqlite`

## Export / Import ទំនិញ (Excel)

Admin → ទំនិញ → «Export Excel» ទាញយកទំនិញទាំងអស់។ «Import Excel» អានឯកសារនោះវិញ ឬឯកសារ inventory ពី Zobaze (`.xlsx`, `.csv` មិនលើស 4 MB)។
មុនបញ្ចូល វាបង្ហាញជាមុនថាមានអ្វីថ្មី និងជួរណាខុស។ ទំនិញដែលមានរួច (កូដដូចគ្នា ឬឈ្មោះ + ពណ៌ដូចគ្នា) មិន add ស្ទួនទេ។
ជួរឈរដែលទទេ មិនប៉ះទិន្នន័យចាស់ទេ។ រូបភាពមិននៅក្នុង Excel ទេ។

## ការបញ្ជាទិញពី Website

ភ្ញៀវដាក់ទំនិញក្នុងកន្ត្រក ហើយបញ្ជាទិញដោយមិនបាច់មានគណនី។ ការបញ្ជាទិញចូល Admin → **ការបញ្ជាទិញ** (មានលេខក្រហមប្រាប់)។
ចុច «ទទួលការបញ្ជាទិញ» ទើបបង្កើតវិក្កយបត្រ និងកាត់ស្តុក។ ថ្លៃដឹកមិនរាប់ក្នុងរបាយការណ៍លក់ទេ។
ថ្លៃដឹក (ក្នុងក្រុង, J&T, វីរៈប៊ុនថាំ) និងចំនួនថ្ងៃប្ដូរ/សង កំណត់ក្នុង Admin → ការកំណត់។

## ពណ៌ / ម៉ូដ

ពណ៌នីមួយៗជាទំនិញដាច់ដោយឡែក (ស្តុក តម្លៃ កូដរៀងខ្លួន) ហើយពណ៌របស់ទំនិញតែមួយមាន `group_id` ដូចគ្នា។ Website បង្ហាញតែ 1 ក្នុងមួយក្រុម។
បន្ថែមពណ៌៖ Admin → ទំនិញ → បើកទំនិញ → «បន្ថែមពណ៌»។

## App Android

App ស្ថិតក្នុង folder ផ្សេង (`12.1 Muoy+Flutter_APK`) ហើយបង្ហាញ `/admin` របស់ Website នេះ។ កែ Website មិនបាច់ធ្វើ APK ថ្មីទេ។
`resources/js/phoneApp.js` ប្រាប់ App ឱ្យបោះពុម្ព រក្សាទុកឯកសារ Excel និងឆែក Update។

## សំឡេងពេលមាន Order

Order ថ្មីពី Website រោទ៍ 10 វិនាទី លើកុំព្យូទ័រដែលបើក Admin ឬ POS និងលើ App Android (1.0.3 ឡើងទៅ) ទោះទូរស័ព្ទចាក់សោ ឬបិទ App។ ពេលម្នាក់មើល Order (`orders.seen_at`) គ្រប់ឧបករណ៍ឈប់រោទ៍។ បិទ/បើក និងសាក៖ ម៉ឺនុយ Admin → «សំឡេង Order»។

`alarm.js` និង `OrderAlarm.vue` សម្រាប់ browser; App សួរ `/api/admin/orders/pulse` ដោយខ្លួនឯង (`OrderWatch.kt`)។

## បោះពុម្ពស្លាក Barcode

Admin → ទំនិញ → «បោះពុម្ពស្លាក Barcode» (ឬរូបម៉ាស៊ីនបោះពុម្ពលើទំនិញនីមួយៗ)។ ជ្រើសទំនិញ ចំនួន ទំហំស្លាក (50×30, 40×30, 30×20 … ឬកំណត់ខ្លួនឯង) រួចបោះពុម្ព។ ម៉ាស៊ីននីមួយៗចាំការកំណត់របស់វា។

- **Y50P (`DP_Y50P_…`)** ប្រើភាសា YPL (`labelLanguages.js` យកតាម [yplib](https://github.com/slastra/yplib), MIT) ឬភាសា `10 FF …` របស់ស៊េរី DP_ ពីអ្នកផលិតដដែល។ (ម៉ាស៊ីនរបស់ហាង DP_Y50P_1282 ប្រើភាសានេះ)។ ម៉ាស៊ីនឈ្មោះផ្សេងមានប៊ូតុង «សាករកភាសា» ចេញស្លាកមានលេខ 1–5 ដើម្បីដឹងថាភាសាណាត្រូវ។ App Android ភ្ជាប់តាម Bluetooth ឬខ្សែ USB។ Chrome ឬ Edge ភ្ជាប់ត្រង់តាម Bluetooth។
- **Xprinter និងម៉ាស៊ីនស្លាកផ្សេង** ប្រើភាសា TSPL តាម App។
- ម៉ាស៊ីនផ្សេងទៀត ប្រើផ្ទាំងបោះពុម្ពរបស់ browser។

`labels.js` គូរស្លាក, `labelPrinter.js` ផ្ញើទៅម៉ាស៊ីន និងស្ដាប់ចម្លើយ (អស់ក្រដាស គម្របបើក…)។ ត្រូវការ App ដែលមាន «Labels» ក្នុងឈ្មោះ browser របស់វា។

## Internet យឺត ឬដាច់

ទូរស័ព្ទ ឬកុំព្យូទ័រនីមួយៗទុកទំព័រ Admin ទំនិញ តម្លៃ ស្តុក និងអតិថិជនមួយច្បាប់ (`resources/js/sw.js`, `kept.js`, `catalogue.js`)។ POS ស្វែងរកក្នុងច្បាប់នោះ ហើយសួរ server តែអ្វីដែលប្ដូរ។
ត្រូវបើក POS ម្ដងពេលមាន Internet សិន ទើបប្រើបានពេលដាច់។

ការលក់ចប់លើម៉ាស៊ីនភ្លាម រួចផ្ញើទៅ server តាមក្រោយ (`unsent.js`)។ ពេលដាច់ Internet វារង់ចាំក្នុងម៉ាស៊ីន ហើយផ្ញើខ្លួនឯងពេលមានវិញ។ `sales.client_key` ធានាថាវិក្កយបត្រមួយមិនកត់ពីរដង។
បង្កាន់ដៃដែលបោះពុម្ពមុនផ្ញើ មានលេខបណ្ដោះអាសន្ន `T0102-153045` (`sales.offline_no`) ហើយរកវាបានក្នុង «ការលក់»។
ត្រូវការ Internet៖ ចូលគណនី, QR មានចំនួនប្រាក់, ប្រាក់ ABA ចូលបិទខ្លួនឯង, របាយការណ៍ និងការកែទំនិញ។

បង្កាន់ដៃចេញខ្លួនឯងពេលបង់រួច។ បិទ/បើកក្នុងផ្ទាំង «គិតលុយ» (ចាំតាមម៉ាស៊ីន)។

## ដំឡើងលើម៉ាស៊ីនថ្មី

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

## កែកូដ

បើក terminal ពីរ៖ `php artisan serve` និង `npm run dev`។ បន្ទាប់ពីកែរួច រត់ `npm run build`។
រត់តេស្ត៖ `php artisan test`

| ទីតាំង | មាតិកា |
|---|---|
| `routes/web.php` | API និងទំព័រទាំងអស់ |
| `app/Http/Controllers/Admin` | ផ្នែកគ្រប់គ្រង |
| `app/Http/Controllers/ShopController.php` | API សាធារណៈ (មិនបង្ហាញថ្លៃដើម ឬចំនួនស្តុកទេ) |
| `resources/js/pages/shop` | ទំព័រ Website |
| `resources/js/pages/admin` | ទំព័រគ្រប់គ្រង |
| `resources/css/app.css` | ពណ៌ និងរចនាបថ |

## ប្រើ MySQL (Laragon) ជំនួស SQLite

Database លំនាំដើមគឺ file `database/database.sqlite`។ ដើម្បីប្រើ MySQL បង្កើត database `muoy_shop` ហើយកែ `.env`៖

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=muoy_shop
DB_USERNAME=root
DB_PASSWORD=
```

រួចរត់ `php artisan migrate --seed`។

## Database លើ TiDB Cloud

ចម្លងទិន្នន័យហាងពីម៉ាស៊ីននេះទៅ TiDB (ជំនួសទិន្នន័យចាស់នៅលើនោះ រួចផ្ទៀងផ្ទាត់គ្រប់ជួរ)៖

```sh
php artisan shop:copy-to-tidb
```

ព័ត៌មានភ្ជាប់នៅក្នុង `.env` (`TIDB_*`)។ រូបថតទំនិញក៏ត្រូវបានផ្ញើទៅដែរ (តែរូបដែលនៅខ្វះ)។
បើ TiDB មានទិន្នន័យថ្មីជាងម៉ាស៊ីននេះ វាឈប់ដោយមិនប៉ះអ្វីទេ។
ប្រើ database តែមួយសម្រាប់លក់ កុំលក់លើទាំងពីរព្រមគ្នា។

## ការបញ្ជាទិញតាម Telegram

ភ្ញៀវចុច «បញ្ជាទិញតាម Telegram» → ការបញ្ជាទិញរក្សាទុកក្នុង Admin (មិនទាន់មានវិក្កយបត្រ) → Telegram ហាងបើកជាមួយសារសរសេរស្រាប់។
វិក្កយបត្រចេញ និងស្តុកកាត់ តែពេលបុគ្គលិកទទួល៖ ក្នុង Admin ឬតាមប៊ូតុងរបស់ bot។

Bot (មិនចាំបាច់)៖ បង្កើតតាម `@BotFather` → ដាក់ `TELEGRAM_BOT_TOKEN` ក្នុង Vercel → Redeploy → Admin → ការកំណត់ → «ភ្ជាប់ Telegram»។
គណនីនីមួយៗភ្ជាប់ដោយខ្លួនឯង។ Bot ដើរតែលើវេបសាយពិត (https)។

ផ្ញើសារបញ្ជាក់ទៅភ្ញៀវក្នុងនាមគណនីហាង (មិនត្រូវការ Premium)៖ បើក Secretary Mode ឱ្យ bot ក្នុង `@BotFather` ហើយភ្ជាប់ bot ក្នុង Telegram ហាង → Settings → Chat Automation។
បើមិនទាន់ភ្ជាប់ ប៊ូតុងក្នុង Admin បើក Telegram ជាមួយសារសរសេរស្រាប់។

QR បង់ប្រាក់៖ អត្ថបទ KHQR របស់ហាងនៅក្នុងតារាង `settings` (key `shop_khqr` សម្រាប់ ABA, `shop_khqr_acleda` សម្រាប់ AC) ហើយមិនបង្ហាញក្នុង Admin ទេ។ ពេលភ្ញៀវផ្ញើការបញ្ជាទិញ កាត QR ដែលមានចំនួនប្រាក់ស្រាប់ (ប្រើបាន 24 ម៉ោង) ផ្ញើទៅភ្ញៀវដោយស្វ័យប្រវត្តិ។
ក្នុង POS → គិតលុយ → «KHQR ABA» ឬ «KHQR AC» បង្ហាញកាតសម្រាប់ភ្ញៀវស្កេន ហើយប៊ូតុង ៛ / $ ខាងលើកាតប្ដូររូបិយប័ណ្ណភ្លាម។ ការលក់ដែលបង់ជារៀល (`sales.in_riel`) ចេញវិក្កយបត្រជា ៛ ទាំងអស់ តាមអត្រាថ្ងៃលក់ ហើយរបាយការណ៍នៅតែជា $។ QR ដែលផ្ញើតាម Telegram គឺ ABA។ Drafts ក្នុង POS រក្សាទុកក្នុង browser របស់ម៉ាស៊ីននោះ។
ហាងត្រូវពិនិត្យប្រាក់ចូលដោយខ្លួនឯង មុនចុចទទួល។ ពេលវិក្កយបត្រចេញ ឬបោះបង់ QR ត្រូវលុបចេញពី chat (ត្រូវការសិទ្ធិ Delete sent messages) ឬប្ដូរជារូបគ្មាន QR។

ប្រាក់ចូល ABA៖ បើក «Bot-to-Bot Communication Mode» ឱ្យ bot ក្នុង `@BotFather` ដាក់ bot ជា Admin ក្នុង Group ដែល PayWay by ABA ផ្ញើសារ ហើយម្ចាស់ហាង (គណនី Telegram ដែលបានភ្ជាប់) វាយ `/aba` ក្នុង Group នោះ។ Bot គ្រាន់តែអាន Group មិនសរសេរអ្វីក្នុងនោះទេ៖ ចម្លើយមកក្នុង chat ផ្ទាល់ខ្លួនរបស់ម្ចាស់ហាង។
ពេលសារប្រាក់ចូលត្រូវនឹងចំនួន និងរូបិយប័ណ្ណក្នុង QR ABA លើ POS ការលក់ចប់ខ្លួនឯង (`bank_payments`)។ 

បង់លើវេបសាយ៖ ពេលមាន `shop_khqr` និង Group ABA ខាងលើ ភ្ញៀវបញ្ជាទិញរួច ឃើញ QR ABA ភ្លាម (ប្រើបាន 15 នាទី)។ ប្រាក់ចូលត្រូវចំនួន ការបញ្ជាទិញចេញវិក្កយបត្រខ្លួនឯង ហើយ bot ប្រាប់បុគ្គលិកជាមួយឈ្មោះអ្នកបង់។ សារ ABA មិនប្រាប់ថាបង់សម្រាប់អ្វីទេ ដូច្នេះបើការបញ្ជាទិញពីរ ឬ POS កំពុងរង់ចាំចំនួនដូចគ្នា ឬ QR ផុតកំណត់ បុគ្គលិកជាអ្នកសម្រេច។ បើគ្មាន Group ការបញ្ជាទិញទៅ Telegram ដូចខាងលើ។

 KHQR AC គ្មានសារ ត្រូវពិនិត្យដោយខ្លួនឯង។

ទិញ 2 ថែម 1៖ ធីកក្នុងទំព័រកែទំនិញ (គ្រប់ពណ៌)។ រៀងរាល់ 3 ដុំនៃទំនិញដដែល ឥតគិតថ្លៃ 1 (ដុំថោកជាងគេ)។ អតិថិជនដែលមានបញ្ចុះតម្លៃ % ផ្ទាល់ខ្លួន មិនប្រើ Promotion ណាមួយទេ៖ គិតតម្លៃធម្មតា ដក % របស់ខ្លួន (POS និង Website)។

Delivery by Grab៖ ដាក់ទីតាំងហាងលើផែនទីក្នុង Admin → ការកំណត់។ ក្នុងសៀមរាប ភ្ញៀវចុចកន្លែងទទួលលើផែនទី ហើយថ្លៃដឹកគិតពីចម្ងាយ (បន្ទាត់ត្រង់ × 1.3)៖ ថ្លៃដើម + ថ្លៃក្នុង 1 km យ៉ាងតិចស្មើថ្លៃអប្បបរមា។
នេះជាការប៉ាន់ស្មាន ព្រោះ Grab មិនផ្សាយតម្លៃដឹកជញ្ជូនផ្លូវការទេ។ ផែនទីមកពី OpenFreeMap (ទិន្នន័យ OpenStreetMap) មិនត្រូវការ key។

## ដាក់លើ Vercel

`Dockerfile` និង `vercel.json` ប្រាប់ Vercel ឱ្យដំណើរការ Laravel ជា container។ Database និងរូបថតនៅ TiDB។
រាល់ពេល push ទៅ `main` Vercel ដាក់កំណែថ្មីដោយខ្លួនឯង។

Vercel → Settings → Environment Variables ត្រូវមាន៖ `APP_KEY`, `APP_URL`, `TIDB_HOST`, `TIDB_PORT`, `TIDB_DATABASE`, `TIDB_USERNAME`, `TIDB_PASSWORD`។
`APP_KEY` បង្កើតដោយ `php artisan key:generate --show`។

បើមាន migration ថ្មី រត់លើ TiDB មុន push៖

```sh
php artisan migrate --database=tidb --force
```

## GitHub

Repo មានតែកូដ។ `.env` database, backup និងរូបថតទំនិញ (`public/uploads`) **មិនចូល GitHub ទេ** ត្រូវរក្សាទុកដោយឡែក។

## មុនដាក់លើ Internet

ក្នុង `.env`៖ `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://ឈ្មោះវេបសាយ`។
រក្សាទុកច្បាប់ចម្លង (backup) database និង folder `public/uploads` ជាប្រចាំ។

# BookLoop - Grāmatu Apmaiņas Platforma

> Skolēna projekts | Izstrādātājs: **Eduards Megnis** | 2026. gads

---

## Par projektu

**BookLoop** ir grāmatu apmaiņas tīmekļa lietotne. Ideja vienkārša - mājās guļ izlasītas grāmatas, kuras kādam citam varētu noderēt. BookLoop ļauj lietotājiem piedāvāt savas grāmatas un apmainīt tās pret citu grāmatām bez maksas.

Rezultātā sanāca pilnvērtīga platforma ar lietotāju kontiem, grāmatu katalogu, apmaiņas sistēmu, vēlmju sarakstu, iekšējo čatu, vērtēšanas sistēmu, karti, divpakāpju pieteikšanos, administrācijas paneli ar statistiku un e-pasta paziņojumiem.

---

## Tehnoloģiskais steks

| Slānis | Tehnoloģija |
|--------|-------------|
| **Backend** | Laravel 13 (PHP 8.4+) |
| **Frontend** | Vue 3 (SPA) + Vue Router |
| **Datubāze** | SQLite |
| **Autentifikācija** | Laravel Sanctum (tokeni) |
| **CSS** | Bootstrap 5 + pielāgota zaļā shēma |
| **Karte** | Leaflet (MapTiler vai OpenStreetMap) |
| **Būvēšana** | Vite |
| **PWA** | Web App Manifest + Service Worker |
| **E-pasts** | Mailtrap (HTTP API sandbox) |
| **Grāmatu katalogs** | Open Library (ārējs API, bez atslēgas) |
| **Rindas** | Laravel Queue |
| **Testi** | PHPUnit + Playwright |

Laravel apstrādā REST API loģiku, Vue veido lietotāja saskarni un komunicē ar API caur Axios. Lietotnei ir tumšais/gaišais režīms un pilns LV/EN valodu atbalsts (admins var pievienot arī citas valodas).

---

## Funkcionalitāte

### 1. Lietotāju sistēma
- Reģistrācija, pieteikšanās, atteikšanās
- Paroles atjaunošana: atjaunošanas saite tiek nosūtīta uz e-pastu. Atbilde vienmēr ir vienāda, lai nevar uzzināt, vai e-pasts ir reģistrēts. Jaunā parole izlogo visas ierīces
- Profila rediģēšana (vārds, e-pasts, parole)
- **E-pasta maiņa ar apstiprinājumu:** uz jauno adresi aiziet saite (`ConfirmNewEmail`), līdz apstiprināšanai paliek vecais e-pasts (`users.pending_email`). Pēc maiņas vecā e-pasta paroles atjaunošanas saite vairs neder
- Apmaiņu vēsture profilā (ar iespēju novērtēt saņemto grāmatu)
- **Stipras paroles:** vismaz 8 simboli, lielie un mazie burti, cipars un simbols
- **Paroles pārbaude ielogotam lietotājam** (profils, 2FA izslēgšana, konta dzēšana, `App\Support\PasswordCheck`): pēc 5 kļūdām 15 min vairs nevar mēģināt. Limits ir uz lietotāju un kopīgs visām vietām, lai ar nozagtu tokenu nevar minēt paroli
- **Sesija:** login glabājas `sessionStorage`, jaunā cilne to saņem no jau atvērtās (BroadcastChannel). Aizverot visus logus, lietotājs tiek izlogots. Restartējot serveri (`App\Support\ServerBoot`), visi tokeni tiek dzēsti un visi izlogoti
- **Konta dzēšana:** jāievada parole, lietotājs tiek anonimizēts ("Deleted user"), viņa grāmatas paslēptas, gaidošās apmaiņas noraidītas un otrs lietotājs saņem paziņojumu. Apmaiņu vēsture un vērtējumi paliek. Vienīgais admins kontu dzēst nevar, adminam jānorāda iemesls

### 2. Divpakāpju pieteikšanās (2FA)
- Ieslēdzama iestatījumos, pēc reģistrācijas vai pirmā login lietotājam to piedāvā
- Pēc paroles uz e-pastu tiek nosūtīts 6 ciparu kods, derīgs 10 minūtes
- Pēc 5 nepareiziem kodiem jāsāk no jauna, kodu var nosūtīt atkārtoti
- "Atcerēties ierīci" - šajā pārlūkā kods 10 minūtes netiek prasīts
- Izslēgšanai jāievada parole

### 3. Grāmatu bibliotēka
- Pievienot, rediģēt, dzēst grāmatas. Grāmatu, kas ir gaidošā apmaiņā, dzēst nevar. Grāmatu, kas ir apmaiņā vai admina pārbaudē, arī rediģēt nevar (lai nevar nomainīt nosaukumu pēc tam, kad otrs to jau pieprasīja)
- Pie grāmatas redzams **"♥ N cilvēki to meklē"**, ja tā ir kāda vēlmju sarakstā (sk. 6a)
- Vāka attēla augšupielāde (vai automātisks krāsu gradients). Bilde pārlūkā tiek samazināta un pārveidota par JPEG, tāpēc pazūd arī GPS dati
- Ieteikumi rakstot - vispirms jau esošās grāmatas, zem tām grāmatas no **Open Library** kataloga (ar izdošanas gadu). Grāmatu, kas pašam jau ir, izvēlēties nevar
- Izvēloties ieteikumu, zem laukiem parādās 🔗 "Tā pati grāmata kā: 1984 - George Orwell ✕". Nosaukumu pēc tam drīkst mainīt (piem. uz latvisko), grāmata paliek tajā pašā kartītē. Ar ✕ sasaisti noņem (sk. 4b)
- 15 žanri, 3 valodas (latviešu, angļu, krievu), 4 fiziskā stāvokļa līmeņi
- Statusi: Pieejama → Aizturēta (gaida apmaiņu) → pēc apmaiņas atkal Pieejama jaunajam īpašniekam. Admins var atzīmēt grāmatu "Pārskatīšanā"
- **Validācija:** nosaukumam vismaz 2 simboli un jāsatur vismaz viens burts vai cipars (lai der "1984"); autoram tikai burti, atstarpes, defises, apostrofi un punkti
- **Auto-formatēšana:** nosaukumam un autoram katrs vārds ar lielo burtu un atstarpes tiek izņemtas (piem. "harry potter" → "HarryPotter"), lai vienādas grāmatas sakristu. Vārdi ar jauktiem burtiem paliek kā ir ("JkRowling", "McDonald"), lai, saglabājot otrreiz, tie nesabojātos (`Book::pascal`)
- Vienam lietotājam nevar būt divas vienādas grāmatas - arī ar citu nosaukumu, ja tās ir vienā grupā (piem. "1984" un "Nineteen Eighty-Four")

### 4. Grāmatu pārlūkošana
- Pieejama arī nereģistrētiem lietotājiem
- Vienāda grāmata pie vairākiem lietotājiem ir viena kartīte ar eksemplāru skaitu (grupē pēc `work_key`, sk. 4b). Atverot to, redzami visi īpašnieki un vērtējumi kopā
- Redzamas tikai pieejamās grāmatas, bez savām un bez tām, kas pašam jau ir
- Meklēšana pēc nosaukuma, autora vai žanra. Ja atbilst kaut viens eksemplārs, parādās visa grupa (meklējot "1984", atrod arī "Nineteen Eighty-Four")
- Filtri pēc vairākiem žanriem un vairākām valodām vienlaicīgi, filtru tagi un poga visu notīrīšanai
- Kārtošana: nosaukums vai autors (A-Z / Z-A), jaunākās, populārākās, labāk novērtētās, tuvākās
- Filtrs pēc attāluma (ja lietotājam ir norādīta atrašanās vieta)
- Kartiņu, tabulas un kartes skats
- Grāmatas logā ir līdzīgu grāmatu ieteikumi (tas pats žanrs vai valoda)
- Lapu numerācija
- URL satur aktīvos filtrus - saite ir kopīgojama

### 4a. Lietotāju meklēšana
- Atsevišķa cilne pārlūkošanas lapā
- Meklēšana pēc lietotāja vārda, kārtošana pēc tuvuma un filtrs pēc attāluma
- Redzams pieejamo grāmatu skaits un dažu grāmatu priekšskatījums, klikšķis atver profilu

### 4b. Vienādas grāmatas ar dažādiem nosaukumiem
Viena un tā pati grāmata var būt ierakstīta dažādi ("1984", "Nineteen Eighty-Four", latviskais tulkojums). Lai tās būtu vienā kartītē, katrai grāmatai un vēlmju saraksta ierakstam ir **`work_key`** (grupas atslēga, `App\Support\WorkKey`):
- parasti `nosaukums|autors` mazajiem burtiem (piem. `harrypotter|jkrowling`)
- `ol:OL1168083W` - grāmata sasaistīta ar Open Library darbu. Open Library vienam darbam pieskaita visus izdevumus un tulkojumus, tāpēc "1984" un "Nineteen Eighty-Four" ir viens ID
- pēc tās grupē kartītes, eksemplārus, vērtējumus, apmaiņu skaitu, vēlmju sarakstu, karti, ieteikumus un grāmatu e-pastus

Kā grāmata nonāk grupā:
1. Izvēlas ieteikumu pievienojot (sk. 3) - saņem tā atslēgu. Kad kāds sasaista ar katalogu, pārējās grāmatas ar to pašu nosaukumu + autoru automātiski pāriet tajā pašā grupā
2. Ieraksta ar roku nosaukumu, kas kādam jau ir - saņem viņa atslēgu (arī ja tā grupa ir apvienota)
3. Admins apvieno ar roku (sk. 12)
4. Komanda `php artisan books:link-catalog` esošajām grāmatām meklē Open Library darbu. Sasaista tikai, ja nosaukums un autors sakrīt (bez atstarpēm, pieturzīmēm, garumzīmēm), pārējās parāda sarakstā. `--dry-run` tikai parāda, neko nemaina

- Sasaistītai grāmatai, izlabojot nosaukumu, atslēga paliek. Nesasaistītai mainās līdzi nosaukumam
- Open Library pieprasījumi iet caur serveri (`App\Support\OpenLibrary`), 3 s taimauts, rezultāti kešoti uz dienu. Ja katalogs nestrādā, ieteikumi ir tikai no mūsu grāmatām
- No formas var atsūtīt tikai `ol:OL…W` atslēgu vai jau esošu, izdomātu nevar

### 5. Atrašanās vieta un karte
- Iestatījumos lietotājs var atzīmēt savu aptuveno vietu kartē, tā tiek noapaļota līdz ~1 km (precīza adrese netiek glabāta)
- Pie grāmatām un lietotājiem redzams aptuvens attālums
- Kopējā karte sākumlapā un pārlūkošanā rāda pieejamās grāmatas pa ~5 km reģioniem, bez lietotāju vārdiem
- Lietotājs var savas grāmatas kartē paslēpt
- Ja `.env` ir `VITE_MAPTILER_KEY`, karte izmanto MapTiler, citādi OpenStreetMap

### 6. Apmaiņas sistēma
1. Lietotājs atrod grāmatu → izvēlas savu grāmatu apmaiņai → nosūta pieprasījumu
2. Abas grāmatas kļūst "Aizturētas"
3. Īpašnieks apstiprina vai noraida - statusu maiņa notiek **datubāzes transakcijā**
4. Apstiprinot grāmatas digitāli pāriet otram īpašniekam
5. Ja viena apmaiņa apstiprināta, pārējie gaidošie pieprasījumi uz tām pašām grāmatām automātiski noraidās un citas iesaistītās grāmatas atkal kļūst pieejamas
6. Pieprasītājs var savu pieprasījumu atcelt

**"Nezinu ko piedāvāt - lai īpašnieks izvēlas":**
1. Pieprasot apmaiņu, var izvēlēties 🎲 opciju, ka īpašnieks pats izvēlēsies grāmatu no pieprasītāja bibliotēkas (`swap_requests.open_offer`, `offered_book_id` paliek tukšs). Vajag vismaz vienu pieejamu grāmatu
2. Aizturēta kļūst tikai pieprasītā grāmata, pieprasītāja grāmatas paliek brīvas
3. Īpašnieks zvaniņā vai My Library spiež **"Izvēlēties grāmatu"** un izvēlas vienu no pieprasītāja pieejamajām grāmatām (vai noraida). Pieņemt bez izvēles nevar
4. Pieprasītājs saņem paziņojumu (`SwapPicked`) un **apstiprina** (grāmatas samainās) vai **noraida** (abas grāmatas atkal brīvas, īpašnieks saņem `SwapChoiceDeclined`)

**Pretpiedāvājums ("Palūgt citu"):**
- Ja pieprasītājs piedāvāja konkrētu grāmatu, īpašnieks var to nepieņemt uzreiz, bet spiest **"⇄ Palūgt citu"** (zvaniņā vai My Library) un izvēlēties citu pieprasītāja pieejamo grāmatu
- Sākotnēji piedāvātā grāmata atkal kļūst pieejama, jaunā - aizturēta
- Pieprasītājs saņem paziņojumu "Anna palūdza Bille nevis HarryPotter" un apstiprina vai noraida, tāpat kā iepriekš

Pieprasījuma solis ir laukā `stage`: `answer` (īpašnieks pieņem/noraida), `pick` (īpašnieks izvēlas), `confirm` (pieprasītājs apstiprina). Grāmatu samainīšana ir vienā vietā (`SwapRequest::complete()`), to lieto gan lietotājs, gan admins.

### 6a. Vēlmju saraksts
- Atsevišķa lapa `/wishlist` (izvēlnē "Wishlist") ar divām cilnēm:
  - **Ko es meklēju** - pievieno nosaukumu + autoru (ar ieteikumiem, arī no Open Library), filtri "Visas / Pieejamas / Gaida", pie katras redzams, cik eksemplāru šobrīd var pieprasīt, un poga "Skatīt"
  - **Ko citi meklē no manis** - manas grāmatas, kuras ir kāda vēlmju sarakstā, ar meklētāju vārdiem un pogu "⇄ Piedāvāt"
- Pievienot var arī grāmatas logā pārlūkošanā (♡ / ♥ poga)
- Ja grāmatas vēl nav nevienam, parādās logs, ka tā pievienota sarakstam un paziņos, kad kāds to pievienos
- Saraksts sakrīt pēc `work_key` (sk. 4b) - kas meklē "1984", saņem ziņu arī par "Nineteen Eighty-Four", ja tās ir vienā grupā
- Kad kāds pievieno grāmatu no saraksta, meklētājs saņem paziņojumu `WishlistMatch` (e-pasts ne biežāk kā reizi 24 h par vienu grāmatu, bez bloķētajiem lietotājiem)
- Ja grāmata nonāk pie paša (pievieno vai dabū apmaiņā), tā pati pazūd no saraksta. Savu grāmatu pievienot nevar, maksimums 50 grāmatas
- Vēlmju saraksts redzams arī **publiskajā profilā**. Ja skatītājam tāda grāmata ir, ir poga "⇄ Piedāvāt manu", kas atver apmaiņas logu. To var izslēgt iestatījumos (privātums), tad citi redz tikai skaitu "+ N ar privātu sarakstu"

### 7. Vērtēšanas sistēma
- 1-5 zvaigžņu vērtējums + neobligāta atsauksme par saņemto grāmatu pēc apmaiņas
- Vidējais vērtējums redzams grāmatu kartītēs (visu eksemplāru vērtējumi kopā)

### 8. Ziņojumu sistēma
- Iekšējais čats starp lietotājiem
- Var sūtīt bildes (JPG, PNG, WEBP līdz 5 MB, arī ar Ctrl+V). Bildes glabājas privāti un atveras tikai ar īslaicīgu parakstītu saiti
- Nelasītu ziņu var rediģēt vai dzēst (labais klikšķis vai garš pieskāriens)
- Jaunu ziņojumu pārbaude ik 3 sekundes
- Nelasīto ziņojumu skaitītājs paneļa navigācijā
- Atbalsta saruna vienmēr redzama sarakstā pirmā

### 9. Paziņojumu sistēma
- Paziņojumi par apmaiņas lēmumiem, jauniem ziņojumiem, admina darbībām ar grāmatām, **admina atbildēm atbalsta čatā**, vēlmju saraksta grāmatām un īpašnieka izvēlēto grāmatu apmaiņā
- Zvaniņš ir navigācijas joslā **visās lapās** (`NotificationBell.vue`), nevis tikai My Library
- Sarkanais skaitlis = īstais nelasīto skaits (serveris skaita visus, ne tikai pirmos 15) + gaidošie apmaiņas pieprasījumi
- Jaunus paziņojumus pārbauda ik 30 s, atverot cilni un pārejot uz citu lapu (fona cilnē nepārbauda)
- Teksti LV/EN pēc izvēlētās valodas, ar ikonu, laiku ("pirms 5 min") un otru rindu (ziņas sākums vai admina iemesls)
- Uzspiežot - paziņojums izlasīts un aizved uz vietu: ziņa -> konkrētā saruna, atbalsts -> konkrētais pieteikums (`/support?ticket=ID`), vēlmju saraksts -> grāmatas logs pārlūkošanā, apmaiņa/grāmata -> My Library
- Atverot sarunu vai atbalsta pieteikumu, attiecīgais paziņojums pats kļūst izlasīts
- Apmaiņas pieprasījumu var pieņemt/noraidīt tieši zvaniņā. Ja jāizvēlas grāmata, poga "Izvēlēties grāmatu" atver izvēles logu My Library lapā (`/dashboard?pick=ID`). Pieprasītājs īpašnieka izvēli var apstiprināt/noraidīt arī zvaniņā
- Pogas zvaniņa galvenē: **"✓ Mark all as read"** (vienmēr redzama, pelēka ja nav ko atzīmēt) un **"Clear"** (izdzēš jau izlasītos, nelasītie paliek)
- Par vienu pieteikumu/sarunu ir tikai viens nelasīts paziņojums, lai nekrājas
- **E-pasta paziņojumi:** lielākā daļa paziņojumu tiek nosūtīti arī uz e-pastu (sk. sadaļu 15)

### 10. Lietotāju bloķēšana
- Lietotājs var bloķēt citu lietotāju no viņa profila vai čata
- Bloķētie lietotāji nevar sūtīt ziņojumus vai pieprasīt apmaiņu
- Filtrēšana darbojas abos virzienos - arī ja otrs bloķē tevi
- Bloķēto saraksts redzams iestatījumu lapā, var atbloķēt jebkurā brīdī

### 11. Iestatījumu lapa
- Vārda, e-pasta un paroles maiņa (e-pastu un paroli var mainīt tikai ar pašreizējo paroli, pēc tam citas ierīces tiek izlogotas, jauno e-pastu jāapstiprina)
- Privātuma iestatījumi: vai rādīt pievienošanās datumu, apmaiņu skaitu, apmaiņu vēsturi, vēlmju sarakstu un grāmatas kartē
- **E-pasti:** 4 atsevišķi slēdži - jaunas grāmatas tuvumā, visvairāk samainītās, populārākie autori, labāk novērtētās (pēc noklusējuma viss izslēgts, sk. sadaļu 15)
- **Aicinājums ieslēgt e-pastus:** pēc ielogošanās apakšā parādās logs (`EmailPrompt.vue`) ar pogām "Izvēlēties iestatījumos" (aizved uz `/settings#emails` un izceļ sadaļu) un "Ne tagad". Rāda vienreiz - kamēr nav ieslēgts neviens e-pasts un logs nav aizvērts (`users.email_prompted`, glabājas serverī, tāpēc citā ierīcē neatkārtojas). Nerāda kopā ar cookie paziņojumu un 2FA ieteikumu
- Divpakāpju pieteikšanās ieslēgšana/izslēgšana
- Atrašanās vietas izvēle kartē
- Bloķēto lietotāju pārvaldība
- Konta dzēšana

### 12. Administrācijas panelis
- Pieejams tikai lietotājiem ar `is_admin = true`, aizsargāts ar `AdminMiddleware`
- **Atsevišķa admin parole:** pēc parastā login admins ievada vēl admin paroli (vismaz 12 simboli). Panelis paliek atvērts 8 stundas konkrētajā sesijā, pārejot uz profilu tas aizveras. 5 nepareizi mēģinājumi = bloķēts uz 15 min
- Pirmo admin paroli uzstāda ar komandu `php artisan admin:password <e-pasts>`
- Katrā cilnē ir meklēšana, filtri, kārtošana un lapošana. Telefonā tabulas rindā redzams tikai galvenais, pārējais pēc "Skatīt vairāk"

**Lietotāji:**
- Redzami visi lietotāji (ID, vārds, e-pasts, grāmatu skaits, reģ. datums, statuss)
- Bloķēt / atbloķēt lietotāju (bloķēts nevar pieteikties, viņa grāmatas pazūd no kataloga). Adminus un sevi bloķēt nevar
- Piešķirt admin tiesības (ar pagaidu paroli, kas jaunajam adminam jānomaina pirmajā ieejā) un atņemt tās
- Lietotāja aptuvenā vieta kartē

**Grāmatas:**
- Redzamas visas grāmatas ar statusu un īpašnieku
- Atzīmēt grāmatu pārskatīšanai (ar iemeslu) un noņemt atzīmi
- **Rediģēt** jebkuru grāmatu: nosaukums, autors, žanrs, valoda, stāvoklis, apraksts un vāka noņemšana. Tie paši validācijas noteikumi kā lietotājam, iemesls obligāts. Īpašnieks saņem paziņojumu (`BookEditedByAdmin`) ar to, kas mainīts un kāpēc. Statusu mainīt nevar - to vada apmaiņas. Sasaistītai grāmatai grupa paliek, īpašniekam nevar sanākt divas vienādas grāmatas
- Dzēst jebkuru grāmatu (ar iemeslu, īpašnieks saņem paziņojumu)
- **Apvienot** vienu un to pašu grāmatu ar dažādiem nosaukumiem: pie vienas spiež "Apvienot", pie otras "Apvienot šeit". Visi eksemplāri un vēlmju saraksti nonāk vienā kartītē. Ja viena ir sasaistīta ar Open Library, paliek tās atslēga
- Pie apvienotām redzams 🔗 "Tā pati grāmata kā: …" un "Open Library" zīmīte. **Atdalīt** atgriež pievienoto nosaukumu (visus tā eksemplārus) atpakaļ savā kartītē

**Statistika:**
- Kopsummas: lietotāji (+ jaunie šonedēļ), grāmatas, pabeigtās un gaidošās apmaiņas, vidējais vērtējums
- Pēdējās 12 nedēļas: jaunie lietotāji un apmaiņas (pieprasījumi / pieņemtās) pa nedēļām
- Populārākie žanri un lietotāji pa pilsētām (tuvākā pilsēta pēc koordinātēm, `App\Support\LatvianCities`), top 8 + "citi"
- Katru grafiku var parādīt arī kā tabulu

**Apmaiņu pieprasījumi:**
- Katra apmaiņa kā kartīte: pa kreisi pieprasītājs un ko viņš atdod, pa labi īpašnieks un ko viņš atdod
- Redzams statuss, cik dienas gaida, kurš un kad pieņēma/noraidīja (`closed_by`: īpašnieks, pieprasītājs, admins, sistēma, dzēsts konts)
- Ja īpašnieks vēl izvēlas grāmatu, tas ir redzams, un pieņemt tad nevar
- Apstiprināt, noraidīt vai dzēst jebkuru pieprasījumu

**Vērtējumi:**
- Redzami visi vērtējumi - zvaigznes, teksts, autors, grāmata

**Karte:**
- Visi lietotāji ar norādītu atrašanās vietu vienā kartē

**Atbalsts:**
- Visas lietotāju atbalsta biļetes, atbildēšana un slēgšana

**Valodu pārvaldība:**
- Pievienot jaunas valodas, rediģēt nosaukumu un karogu, deaktivizēt/aktivizēt (angļu valodu noņemt nevar)
- Rediģēt jebkuru tulkojuma atslēgu no admin paneļa (labojumi glabājas datubāzē)

**Ziņojumi** (`AdminAlertController`, `App\Support\AdminAlerts`):
- Cilne ar lietām, kas jāpārbauda vai jāsalabo. Pie cilnes sarkans skaitlis (atjaunojas ik 30 s), e-pasti netiek sūtīti
- Veidi:
  - 📚 **Iespējami dublikāti** - vienāds nosaukums, bet dažādas grupas (piem. autors "JkRowling" un "J.K.Rowling"). Ziņojumā redzamas visas versijas, poga "Apvienot visas šeit"
  - ⏳ **Iestrēgušas apmaiņas** - pieprasījums gaida ilgāk par 7 dienām. Var uzreiz pieņemt vai noraidīt
  - 🔒 **Drošība** - konts bloķēts pēc 5 nepareizām parolēm, nepareiza admin parole (skaitlis ×N rāda, cik reizes)
  - 🚫 **Aizdomīgi lietotāji** - bloķējuši 3+ lietotāji, 2+ vērtējumi ar 1★ par atdotajām grāmatām, 10+ grāmatas stundas laikā
- Viena lieta = viens ziņojums (`admin_alerts.key`), atkārtojoties palielinās skaitlis, nevis krājas jauni
- Pogas: "Skatīt grāmatās / apmaiņās / lietotāju" (atver cilni ar meklēšanu), **Atrisināts**, **Ignorēt** (par šo lietu vairs neziņo)
- Atrisinātais atkārtojoties atveras no jauna. Dublikāti un apmaiņas atrisinās paši, kad problēmas vairs nav (sadaļā "Slēgtie" redzams "atrisinājās pats")
- Pogā "Slēgtie" - pēdējie 100 atrisinātie un ignorētie ar to, kurš un kad slēdza, var atvērt atkal

**Audita žurnāls:**
- Katrs admin lēmums tiek ierakstīts `admin_logs` tabulā (arī grāmatu labošana, apvienošana un atdalīšana), arī neveiksmīgi admin paroles mēģinājumi
- Redzams: admins, darbība, mērķis, iemesls, laiks

Pilns LV/EN tulkojums, tumšā režīma atbalsts.

### 13. Atbalsta biļešu sistēma
- Lietotāji var iesniegt atbalsta biļetes. Iemeslu izvēlas no saraksta ar meklēšanu (konts, grāmata, apmaiņa, grāmata nepienāca, lietotājs, saturs, kļūda, ieteikums, cits), pašam jāraksta tēma tikai pie "Cits"
- Adminam biļetes var filtrēt pēc iemesla, katram iemeslam ir sava ikona
- Sarunu veidols - lietotājs un admins var atbildēt uz biļeti, jaunas ziņas pārbauda ik 4 sekundes
- Admins var slēgt biļetes, lietotājs slēgtai biļetei atbildēt nevar
- Admina atbilde slēgtu biļeti atver atpakaļ

### 14. Privātuma politika
- Atsevišķa lapa pieejama no kājenes
- Aprakstīta konta dzēšanas un bloķēšanas politika
- Pilns LV/EN tulkojums

### 15. E-pasta paziņojumi
- **Mailtrap sandbox** - e-pasti tiek pārtverti testēšanas vidē, nevis sūtīti īstiem adresātiem
- **Laravel Queue** - `NewMessage`, `SwapAccepted`, `SwapDeclined`, `SwapPicked` un `WishlistMatch` ir rindā liekami. Pašlaik `.env` ir `QUEUE_CONNECTION=sync`, tāpēc tie tiek nosūtīti uzreiz
- Paziņojumu veidi:
  - `SwapAccepted` - apmaiņa apstiprināta, raksta ko katra puse saņēma (paziņojums + e-pasts)
  - `SwapDeclined` - apmaiņa noraidīta (paziņojums + e-pasts)
  - `SwapPicked` - īpašnieks izvēlējās grāmatu, jāapstiprina (paziņojums + e-pasts)
  - `SwapChoiceDeclined` - pieprasītājs noraidīja īpašnieka izvēli (tikai paziņojums)
  - `WishlistMatch` - grāmata no vēlmju saraksta kļuva pieejama (paziņojums + e-pasts ne biežāk kā reizi 24 h)
  - `ConfirmNewEmail` - saite jaunā e-pasta apstiprināšanai (tikai e-pasts)
  - `NewMessage` - jauns ziņojums čatā, sūta tikai vienreiz, kamēr iepriekšējā ziņa nav izlasīta (paziņojums + e-pasts)
  - `BookUnderReview` - admins atzīmēja grāmatu pārskatīšanai (paziņojums + e-pasts)
  - `BookDeletedByAdmin` - admins dzēsa grāmatu, ar iemeslu (paziņojums + e-pasts)
  - `BookEditedByAdmin` - admins izlaboja grāmatu, ar mainītajiem laukiem un iemeslu (paziņojums + e-pasts)
  - `SwapUnavailable` - otrs lietotājs izdzēsa kontu, apmaiņa vairs nav iespējama (tikai paziņojums)
  - `SupportReply` - admins atbildēja atbalsta čatā (tikai paziņojums, viens kamēr nav izlasīts)
  - `LoginLocked` - 5 neveiksmīgi pieteikšanās mēģinājumi, konts bloķēts 15 min (tikai e-pasts)
  - `TwoFactorCode` - 2FA kods (tikai e-pasts)
  - `DigestEmail` - 4 atsevišķi grāmatu e-pasti, katrs tikai tiem, kas to ieslēguši (sk. zemāk)

#### E-pastu veidnes
Visi e-pasti izmanto Laravel Markdown mail veidnes, kas pārveidotas BookLoop stilā (`resources/views/vendor/mail/`):
- **Tēma** `html/themes/default.css` - tās pašas krāsas kā lapā (zaļš `#3a6b3e`, krēmīgs fons, Georgia virsraksti)
- **Izkārtojums ar tabulām**, nevis flex/grid - tā strādā arī Outlook Classic, kas e-pastus zīmē ar Word
- **CSS inline** - Laravel pirms sūtīšanas ieliek stilus pie katra elementa, jo Gmail izmet `<style>` bloku
- **Responsīvs režģis** (max 640px) - uz datora grāmatu kartītes ir 3 blakus (vāks augšā), telefonā viena zem otras (vāks pa kreisi, teksts pa labi)
  - kartītes ir `inline-block` div ar `max-width: 190px` - ja nav vietas, tās pašas pāriet nākamajā rindā (strādā arī Gmail bez media query)
  - Outlook Classic neprot inline-block, tam ir slēpta tabula `<!--[if mso]>...<![endif]-->` ar 3 šūnām rindā, ko citi klienti neredz
  - media query (`max-width: 620px`) telefonā izstiepj kartītes pa visu platumu, poga kļūst pilna platuma
  - "Most swapped" e-pastā augšā 3 nedēļas skaitļi vienā rindā (jaunas grāmatas, apmaiņas, pieejamās) - parasta tabula, paliek blakus arī telefonā
- **Dark mode** - `color-scheme: light dark` un `@media (prefers-color-scheme: dark)` krāsas (Apple Mail, iOS, Outlook.com). Gmail šo ignorē un krāsas apgriež pats
- **Logo kā teksts** (📚 BookLoop), nevis bilde - nav jāielādē no servera un tumšajā režīmā neizskatās dīvaini
- `html/book-grid.blade.php` - grāmatu kartītes (vāks vai 📖, numurs, nosaukums, autors, "badge")
- `html/stats.blade.php` - statistikas kartītes
- Katrai komponentei ir arī `text/` versija vienkāršajam teksta e-pastam
- Lietotāja teksts (vārds, grāmatas nosaukums, ziņa) e-pastos tiek escapots ar `App\Support\Md`, lai `[teksts](saite)` nekļūst par īstu saiti

| Klients | Atbalsts |
|---|---|
| Mailtrap sandbox | ✅ ķer visus e-pastus, tab **HTML Check** rāda atbalstu pa klientiem |
| Gmail (web + app) | ✅ katrs e-pasts krietni zem ~102 KB (virs tā Gmail apgriež) |
| Outlook Classic | ✅ tabulas; stūri nav noapaļoti |
| New Outlook / Outlook.com | ✅ |
| Apple Mail / iOS | ✅ ar dark mode |

> Mailtrap **sandbox** īstiem adresātiem neko nesūta.

**Vāku bildes:** Gmail un Outlook bildes ielādē caur saviem serveriem, kas `localhost` neredz. Tāpēc, ja `APP_URL` ir `localhost`/`127.0.0.1`/`*.test`, vāki tiek **pielikti pašam e-pastam** (inline, `cid:`) un rādās jebkurā klientā. Uz publiska servera tiek izmantotas parastas saites (e-pasts mazāks). Ar roku: `MAIL_EMBED_IMAGES=true` vai `false`. Saites uz grāmatām gan ved uz `APP_URL`, tāpēc lokāli tās atveras tikai tavā datorā.

**Īsti e-pasti dažām adresēm** (`MAIL_MAILER=split`, `App\Mail\SplitTransport`):
- adreses no `MAIL_REAL_RECIPIENTS` (ar komatu) saņem e-pastus pa īstam caur Gmail SMTP, **visas pārējās** iet uz Mailtrap sandbox kā līdz šim
- strādā visiem e-pastiem (grāmatu e-pasti, 2FA kodi, paziņojumi, paroles atjaunošana)
- ja e-pastam ir vairāki adresāti un kaut viens nav sarakstā - viss iet uz sandbox
- vajag `REAL_MAIL_USERNAME` (gmail adrese, no kuras sūta) un `REAL_MAIL_PASSWORD` - Google **app password** (myaccount.google.com/apppasswords, kontam jābūt ieslēgtai 2-step verification). Ja parole tukša, arī saraksta adreses iet uz Mailtrap
- Gmail sūtītāju vienmēr parāda kā `REAL_MAIL_USERNAME`, nevis `noreply@bookloop.lv`. Limits ~500 e-pasti dienā
- lai e-pasts pienāk Outlook, sarakstā liek @outlook.com/@hotmail.com adresi vai Gmail kontu pievieno Outlook programmā

**Priekšskatījums pārlūkā** (tikai `APP_ENV=local`, neko nesūta, `?user=ID` konkrētam lietotājam):
- http://localhost:8000/dev/mail/digest/nearby - jaunas grāmatas tuvumā
- http://localhost:8000/dev/mail/digest/popular - visvairāk samainītās
- http://localhost:8000/dev/mail/digest/authors - populārākie autori
- http://localhost:8000/dev/mail/digest/rated - labāk novērtētās
- http://localhost:8000/dev/mail/notification - parasts paziņojums (jauna ziņa)

#### Grāmatu e-pasti (`DigestEmail`)
Katra tēma ir **atsevišķs e-pasts** ar savu tēmu (subject), savu dienu un savu ieslēgšanas slēdzi:

| Veids | E-pasts | Kad | Saturs |
|---|---|---|---|
| `nearby` | 📍 New books near you | pirmdienās | pēdējās 7 dienās pievienotas, 25 km rādiusā (bez savām un bloķēto lietotāju grāmatām) |
| `popular` | 🔁 Most swapped books | trešdienās | pēdējās 30 dienās (ja nav, tad visu laiku) + nedēļas skaitļi |
| `authors` | ✍️ Popular authors | piektdienās | autori pēc apmaiņu skaita |
| `rated` | ⭐ Top rated books | sestdienās | vidējais vērtējums, vismaz 2 vērtējumi |

- Katrā e-pastā līdz 6 grāmatām (datorā 3×2)
- Vāks, nosaukums un "View book →" ved uz `/browse?title=...&author=...` - lapa uzreiz atver tieši šīs grāmatas logu ar visiem eksemplāriem (ja nevienam tā šobrīd nav, logs to parāda). Autora kartīte ("See their books →") ved uz `/browse?search=autors` - visas viņa grāmatas
- Poga apakšā atver Browse ar atbilstošu filtru: tuvumā - `?sort=newest&max_km=25`, most swapped un autori - `?sort=most_swapped` (jauna kārtošana pēc pieņemto apmaiņu skaita), top rated - `?sort=top_rated`
- Admina dzēstās vai pārbaudāmās grāmatas netiek rādītas
- Visiem veidiem viens skats `resources/views/mail/digest.blade.php`, teksti ir `DigestEmail::COPY`

GDPR prasības:
- Sūta **tikai** tiem, kas konkrēto e-pastu ieslēguši iestatījumos (tabula `email_subscriptions`, pēc noklusējuma nekas nav ieslēgts)
- Katrā e-pastā ir saite **"Unsubscribe from these"** - atrakstās tikai no šī veida, pārējie paliek. Parakstīta saite (`/email/unsubscribe/{id}/{veids}?signature=...`), strādā bez ielogošanās
- `List-Unsubscribe` + `List-Unsubscribe-Post` headeri - Gmail un Outlook rāda pogu "Unsubscribe" pie e-pasta (one-click POST uz `/api/email/unsubscribe/{id}/{veids}`)
- Dzēšot kontu, visas piekrišanas tiek dzēstas

Sūtīšana:
```bash
php artisan bookloop:emails                              # visi veidi, katrs kā atsevišķs e-pasts
php artisan bookloop:emails popular                      # tikai viens veids (nearby, popular, authors, rated)
php artisan bookloop:emails popular --user=epasts@x.lv   # tikai vienam lietotājam
php artisan bookloop:emails --force                      # arī ja šonedēļ jau sūtīts
php artisan schedule:work                                # palaiž scheduler lokāli
```
- Scheduler (`routes/console.php`) katru veidu palaiž **savā dienā 9:00** (Rīgas laiks), lai lietotājs nedabū 4 e-pastus vienā rītā. Serverī vajag cron ar `php artisan schedule:run` katru minūti
- Katru veidu vienam lietotājam ne biežāk kā reizi 6 dienās (`email_subscriptions.sent_at`), ja vien nav `--force`
- Ja konkrētajā e-pastā nav ko rādīt (piem. nav atrašanās vietas vai jaunu grāmatu tuvumā), tas netiek sūtīts
- Kopējie saraksti tiek aprēķināti vienreiz, "tuvumā" katram lietotājam atsevišķi

---

## Datubāzes struktūra

```
users                   - lietotāju konti (is_admin, is_blocked, admin_password, atrašanās vieta, 2FA, email_prompted, pending_email, show_wishlist)
email_subscriptions     - kurus e-pastus lietotājs ieslēdzis (type: nearby/popular/authors/rated, sent_at)
books                   - grāmatu katalogs (work_key - grupa, sk. 4b)
swap_requests           - apmaiņas pieprasījumi (open_offer, closed_by, closed_at)
wishlists               - vēlmju saraksts (title, author, work_key, notified_at)
messages                - ziņojumi starp lietotājiem (arī bildes)
notifications           - sistēmas paziņojumi
ratings                 - grāmatu vērtējumi pēc apmaiņas
blocks                  - bloķēto lietotāju saraksts
complaints              - atbalsta biļetes (category)
complaint_messages      - ziņas biļešu iekšienē
admin_logs              - admina darbību audita pieraksts
admin_alerts            - ziņojumi adminam (type, key, data, count, status: open/resolved/dismissed)
languages               - valodu reģistrs (sākumā en, lv)
translation_overrides   - admin rediģējami tulkojumi datubāzē
two_factor_challenges   - nosūtītie 2FA kodi (glabāti kā hash)
trusted_devices         - atcerētās ierīces 2FA
personal_access_tokens  - Sanctum tokeni (arī admin_until)
password_reset_tokens   - paroles atjaunošanas tokeni
sessions                - sesijas
cache, cache_locks      - kešs (arī login mēģinājumu skaitītāji)
jobs, job_batches       - Laravel Queue rinda
failed_jobs             - neizdevušies rindas uzdevumi
```

---

## Pieejamība (WCAG 2.1 AA)

- Galvenie modālie logi (grāmatas detaļas, grāmatas pievienošana/rediģēšana, dzēšana, apmaiņa) ar `role="dialog"` un `aria-modal`
- Kļūdu paziņojumi ar `role="alert"`
- Ziņojumu saraksts ar `role="log"` un `aria-live`
- Ikonas pogas ar `aria-label` un `aria-pressed` stāvoklis pārslēgšanas pogām
- Klaviatūras navigācija uz klikšķināmiem elementiem
- Pieteikšanās, reģistrācijas, paroles un iestatījumu formās lauki saistīti ar `<label for="">`
- **Skip-to-main navigācija** - redzama ar Tab taustiņu, ļauj ekrānlasītāju lietotājiem apiet navigāciju

---

## PWA

Lietotne ir instalējama kā progresīvā tīmekļa lietotne (PWA):
- `manifest.json` ar ikonām un tēmas krāsu
- Service Worker kešo savus failus (network-first stratēģija), bez tīkla atver sākumlapu no keša
- API pieprasījumi un parakstītās bilžu saites nekad netiek kešotas

---

## Drošība

- Paroles saglabātas kā bcrypt hash (arī admin parole)
- **Stipras paroles:** minimums 8 simboli, lielie + mazie burti, cipars, speciālais simbols
- API aizsargāts ar Sanctum tokeniem
- Divpakāpju pieteikšanās ar e-pasta kodu
- Pēc 5 nepareizām parolēm pieteikšanās bloķēta uz 15 min un lietotājs saņem e-pastu
- Ātruma ierobežojumi pieteikšanās, reģistrācijas, ziņu, apmaiņu un citiem maršrutiem
- Piederības pārbaudes - lietotājs var mainīt tikai savus datus
- Ievades validācija visos API galapunktos
- Transakcijas apmaiņas operācijām
- Admin maršruti aizsargāti ar `AdminMiddleware` un atsevišķu admin paroli
- Bloķēti lietotāji nevar pieteikties sistēmā
- Atrašanās vieta noapaļota, čata bildes privātas
- Login tokeni der 30 dienas (`SANCTUM_EXPIRATION` minūtēs), paroles maiņa vai atjaunošana izlogo citas ierīces
- E-pasta maiņai vajag pašreizējo paroli, jaunā adrese jāapstiprina ar parakstītu saiti
- Paroles minēšana ielogotā kontā ierobežota (5 kļūdas = 15 min), apmaiņā esošas grāmatas nevar rediģēt
- Login glabājas tikai līdz logu aizvēršanai, servera restarts izlogo visus
- Atrakstīšanās saites e-pastos ir parakstītas (nevar atrakstīt citu lietotāju), lietotāja teksts e-pastos escapots
- **HTTP drošības galvenes** - `SecurityHeaders` middleware visās atbildēs: `X-Frame-Options`, `X-Content-Type-Options`, `X-XSS-Protection`, `Referrer-Policy`, `Permissions-Policy`

---

## Projekta struktūra

```
app/Http/Controllers/   ← 19 API kontrolieri (ieskaitot AdminController, AdminAlertController, WishlistController, EmailChangeController, TwoFactorController)
app/Http/Middleware/    ← AdminMiddleware, SecurityHeaders
app/Models/             ← 14 modeļi (User, Book, SwapRequest, Wishlist, Message, Rating, Block, Complaint, ComplaintMessage, AdminLog, AdminAlert, Language, TranslationOverride, EmailSubscription)
app/Notifications/      ← 14 paziņojumi (sk. sadaļu 15)
app/Mail/               ← DigestEmail (grāmatu e-pasti, viens veids = viens e-pasts), SplitTransport (īsti e-pasti dažām adresēm)
app/Console/Commands/   ← bookloop:emails, bookloop:load-test, db:seed-export, books:link-catalog
routes/console.php      ← admin:password, auth:logout-all
app/Support/            ← TwoFactor (2FA), Distance (attālums), Chat (čats), Digest (e-pastu dati), Md (markdown escape),
                          PasswordCheck, ServerBoot, WishlistMatcher, LatvianCities,
                          WorkKey (grāmatu grupas), OpenLibrary (katalogs), AdminAlerts (ziņojumi adminam)
resources/views/vendor/mail/ ← e-pastu veidnes un tēma (BookLoop stils)
resources/views/mail/   ← grāmatu e-pastu saturs (digest.blade.php, kopīgs visiem veidiem)
resources/js/
  components/           ← 37 Vue komponentes (ieskaitot Admin.vue, AdminStats.vue, AdminAlerts.vue, Wishlist.vue, BooksMap.vue, Messages.vue)
  router/router.js      ← Vue Router (ar admin maršrutu un sardzi)
  translations.js       ← visi UI teksti LV/EN (~800 atslēgas katrai valodai)
  authStore.js / langStore.js / themeStore.js
routes/api.php          ← ~100 REST API galapunkti
tests/Feature/          ← PHPUnit testi
tests/e2e/              ← Playwright testi
```

---

## Kā palaist

Vajag **PHP 8.4+** (ar `fileinfo`, `mbstring`, `openssl`, `pdo_sqlite`, `curl`, `zip`), **Composer** un **Node.js**.

**Pirmo reizi:**
```bash
composer install
npm install
```

> `.env` fails ir iekļauts repozitorijā un jau norāda uz datubāzi `bookloop` projekta mapē. Ja vajag īstus e-pastus, `.env` jāieliek savs `MAILTRAP_API_KEY` un `MAILTRAP_INBOX_ID`.

**Palaist izstrādes vidi:**
```bash
composer run dev
```
Tas palaiž reizē Laravel serveri, rindu un Vite. Lapa atveras **http://localhost:8000**.

**Testi:**
```bash
composer run test       # PHPUnit
npm run test:e2e        # Playwright (izmanto atsevišķu datubāzi database/e2e.sqlite)
```

Ja Playwright chromium neveras (piem. darba datorā bloķē group policy), var izmantot Edge:
```powershell
$env:PW_CHANNEL="msedge"; npm run test:e2e
```

**Veiktspēja (NFP-01, NFP-02):**
- `PerformanceTest` (iekš `composer run test`) ieliek 10 000 grāmatas un pārbauda, ka meklēšana atbild ātrāk par 3 s.
- Slodzes tests ar 100 vienlaicīgiem pieprasījumiem jālaiž pret Docker, jo `php artisan serve` apstrādā tikai vienu pieprasījumu vienlaicīgi:
```bash
docker compose exec app php artisan db:seed --class=PerformanceSeeder --force
docker compose exec app php artisan bookloop:load-test http://localhost
```
`PerformanceSeeder` pievieno 200 lietotājus (`perf1..perf200@bookloop.test`) un 10 000 grāmatas, tāpēc to nelaid uz īstās datubāzes.

> Datubāze ar demo datiem ir iekļauta repozitorijā (fails `bookloop`) - migrācijas palaist nav nepieciešams.

**Admin parole:**
```bash
php artisan admin:password epasts@piemers.lv
```

**Sasaistīt esošās grāmatas ar Open Library** (sk. 4b):
```bash
php artisan books:link-catalog --dry-run   # tikai parāda
php artisan books:link-catalog             # sasaista
```

### Palaist ar Docker (uz jebkura datora)

Vajag tikai **Docker Desktop** (Windows/Mac) vai **Docker Engine** (Linux) - PHP, Node un Composer nav jāuzstāda.

```bash
git clone https://github.com/Megniss/BL-PROJ.git
cd BL-PROJ
docker compose up -d --build
```

Lapa atveras **http://localhost:8080**. Pirmā būve aizņem dažas minūtes.

- Datubāze pirmajā palaišanā ir kopija no faila `bookloop`, tāpēc lietotāji un grāmatas ir tie paši.
- Datubāze un augšupielādētās bildes glabājas Docker "volume" un saglabājas arī pēc restarta.
- E-pasti (arī 2FA kodi) tiek sūtīti uz Mailtrap sandbox iesūtni (iestatījumi `.env.docker`), tāpat kā lokāli.
- Ja `.env` ir `VITE_MAPTILER_KEY`, karte izmanto MapTiler, citādi OpenStreetMap.
- Docker konteinerī scheduler nestrādā, grāmatu e-pastus var nosūtīt ar roku: `docker compose exec app php artisan bookloop:emails`

```bash
docker compose down      # apturēt
docker compose down -v   # apturēt un izdzēst datus (nākamreiz sāks no jauna)
```

---

## Ko es iemācījos

- REST API projektēšana ar Laravel
- Vue 3 SPA izveide ar Vue Router un reaktīvo stāvokli
- Tokenu autentifikācija ar Sanctum
- Datubāzes relāciju modelēšana un transakcijas
- Droša koda rakstīšana (validācija, autorizācija, rate limiting)
- Pilna stack izstrāde - no migrācijām līdz pogas krāsai ekrānā
- PWA izveide ar Service Worker un Web App Manifest
- Pieejamības standarti (WCAG 2.1 AA)
- **Asinhrona uzdevumu apstrāde ar Laravel Queue**
- **E-pasta sūtīšana caur Mailtrap HTTP API**
- **Admin paneļa izveide ar lomu pārvaldību**
- **Divpakāpju pieteikšanās un kartes ar Leaflet**
- **Automātiskie testi ar PHPUnit un Playwright**
- **Docker konteineri**
- **Ārēja API integrācija (Open Library) un datu apvienošana**

---

*"Grāmatai pienākas jauns lasītājs, ne putekļi uz plaukta."*

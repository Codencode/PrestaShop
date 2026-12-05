// TODO <cnc> ===== traduzioni template email =====
// Prima dello squash finale e della pubblicazione della PR eliminare:
// - cartella `_note/`
// - cartella `mails/themes/temp/`

# PrestaShop — Traduzioni dei temi e-mail

**Stato (05/12/2026): IN CORSO — Step 1, Step 2 e Step 3 approvati. Test eseguiti dall'utente: unitari 24/24 (72 asserzioni), integrazione 29/29 (153 asserzioni), nessun fallimento, errore o warning. Deprecazioni PHPUnit invariate. PHPStan, PHP CS Fixer e lint YAML superati. Step 4 non avviato.**

## 1. Contesto e problema

Analisi iniziale: `D:/cms/Prestashop/_Github/PrestaShop-dev-9.2` (versione dichiarata: PrestaShop 9.2.2).

Sviluppo attuale: branch `fix-mail-theme-translation-extraction`, ribasato su `upstream/develop` e trasferito in un altro repository locale. Root attuale: `D:/cms/Prestashop/_Github/PrestaShop-dev`. Destinazione prevista della PR: `develop`.

PrestaShop consente di creare temi e-mail personalizzati, ma le nuove stringhe traducibili contenute nei loro template Twig non sono disponibili nell'interfaccia `Design > Tema Email > Traduci e-mails`. Le stringhe già presenti nel dizionario, invece, possono essere cercate e tradotte normalmente. Il problema è stato osservato manualmente; l'analisi statica di Codex ne ha individuato la causa nel caricamento del catalogo, non nella rinomina del tema.

Il comportamento è una limitazione strutturale dell'implementazione attuale, classificabile come bug funzionale. Lo sviluppo prosegue su `develop`; resta da concordare con i maintainer la classificazione come bug fix o nuova funzionalità e, se necessario, confermare la destinazione della PR.

## 2. Template di prova e riproduzione

L'archivio [temp.zip](temp.zip), da conservare nella stessa cartella di questo documento, contiene una copia del tema nativo `modern`, rinominata `temp`, con i riferimenti Twig adattati al nuovo nome e una nuova e-mail di prova.

- Tema: `temp`.
- Nuovo layout: `deliverd` (nome mantenuto intenzionalmente, non `delivered`).
- File: `temp/core/deliverd.html.twig`.
- Layout ereditato: `@MailThemes/temp/components/layout.html.twig`.
- Dominio: `Emails.Body`.

Stringhe esatte del file, verificate nell'archivio:

```twig
{{ 'Order delivered'|trans({}, 'Emails.Body', locale) }}
{{ 'Your order has been delivered!'|trans({}, 'Emails.Body', locale) }}
{{ 'Thank you for shopping with us. We hope you enjoy your purchase!'|trans({}, 'Emails.Body', locale) }}
```

Il primo testo è il titolo; gli altri due costituiscono il corpo della mail. È un template dimostrativo, non una configurazione completa per l'invio automatico a seguito di un cambio di stato dell'ordine.

### Procedura

1. Estrarre `temp.zip` in `mails/themes/`, ottenendo `mails/themes/temp/core/deliverd.html.twig`.
2. Accedere al Back Office e aprire `Design > Tema Email > Traduci e-mails`.
3. Selezionare una lingua di destinazione e cercare `Your order has been delivered!` (incluso il punto esclamativo).
4. Verificare che la nuova stringa non sia disponibile. Cercare anche una stringa già presente nel dizionario `EmailsBody` e verificare che sia traducibile.

**Risultato prima della correzione:** le stringhe nuove non compaiono nell'editor, mentre quelle del dizionario sono disponibili.

**Risultato atteso:** tutte le nuove stringhe traducibili dei temi e-mail disponibili devono poter essere cercate, modificate e salvate tramite l'editor esistente.

### Verifiche ulteriori

Verifiche manuali riportate dall’utente (05/12/2026):

| Scenario | Senza modifica | Con modifica |
| --- | --- | --- |
| Nuove stringhe nel tema personalizzato `temp` | Non disponibili | Disponibili |
| Nuovo layout `deliverd` in `modern` | Non disponibili | Disponibili |
| Nuova stringa in un layout esistente di `modern` | Non disponibile | Disponibile |

Sul branch di lavoro l'utente ha verificato con esito positivo anche la ricerca, il salvataggio, la persistenza dopo il ricaricamento, la rigenerazione delle e-mail tradotte e il funzionamento delle traduzioni preesistenti. Reset, temi forniti dai moduli e diversi casi limite sono coperti dai test automatici dello Step 3; per le verifiche manuali dei moduli si veda la sezione seguente. Restano da valutare le prestazioni e le eventuali regressioni nelle verifiche definitive. Ripristinare eventuali modifiche dimostrative a `modern` prima della PR.

### Verifica dei layout e-mail forniti dai moduli

È stato aggiunto alla cartella `_note/` il modulo dimostrativo [test_email.zip](test_email.zip), che registra il layout `test_email` nel solo tema nativo `modern` tramite l'hook `actionListMailThemes`. Il modulo è stato semplificato eliminando il layout `classic`, il metodo `getContent()`, il form di configurazione e la logica di invio. Mantiene il template Twig `@Modules/test_email/mails/layouts/modern.html.twig` e la stringa originale nel dominio `Emails.Body`.

L'utente ha riferito un esito positivo della prova manuale di traduzione con la versione precedente del modulo sul branch di lavoro e ha successivamente confermato il funzionamento della versione semplificata. Il dettaglio delle singole verifiche (ricerca, salvataggio, persistenza e rigenerazione) non è stato riportato separatamente per questa versione. Resta da documentare il confronto senza la correzione.

Il modulo sarà allegato direttamente alla futura PR e richiamato nella sezione **How to test**, come materiale di verifica QA aggiuntivo rispetto a `temp.zip`. Specificare che il modulo supporta esclusivamente `modern` e che non richiede una configurazione SMTP né l'invio di messaggi.

Procedura da includere nelle istruzioni QA:

1. Installare il modulo `test_email` dall'archivio allegato alla PR (se già installato in una versione precedente, sostituirlo con quella semplificata).
2. Accedere a `Design > Tema Email > Traduci e-mails` e selezionare la lingua desiderata, ad esempio l'italiano.
3. Cercare `This is a test email sent from the Test email module.` nel dominio `Emails.Body`. Prima della correzione ci si aspetta che la nuova stringa non sia disponibile; dopo la correzione deve essere disponibile (effettuare il confronto senza traduzioni personalizzate residue).
4. Tradurre la stringa, salvarla e ricaricare la pagina per verificarne la persistenza.
5. Rigenerare le e-mail per il tema `modern` e la lingua scelta; verificare la traduzione nel file HTML generato per il layout `test_email` nella directory delle e-mail del modulo.
6. Al termine, rimuovere il modulo dimostrativo e le eventuali traduzioni di prova tramite il normale flusso di reset.

Il modulo è destinato esclusivamente alle verifiche manuali: non deve essere incluso nel commit definitivo né costituire una dipendenza dei test automatici.

## 3. Analisi tecnica di Codex

### Flusso originale (prima della correzione)

| Percorso | Definizione | Provider |
| --- | --- | --- |
| Albero traduzioni e-mail | `MailsBodyProviderDefinition` | `CoreCatalogueLayersProvider` |
| Caricamento singolo dominio | `CoreDomainProviderDefinition` | `CoreCatalogueLayersProvider` |

- `MailThemeController::translateBodyAction()` (riga 344) apre l'interfaccia con `type=mails_body`, senza passare un tema specifico.
- `MailsBodyProviderDefinition` seleziona i domini `EmailsBody*`; `CatalogueProviderFactory::getProvider()` restituisce il provider comune.
- `CoreCatalogueLayersProvider::getDefaultCatalogue()` (riga 101) carica i cataloghi da `translations/default`, incluso `EmailsBody.xlf`, e le eventuali stringhe ExtraProperty. Non scandisce i temi e-mail. Le traduzioni XLF della lingua e le personalizzazioni nel database sono caricate separatamente.
- `TranslationCatalogueBuilder::getRawCatalogue()` (riga 144) itera esclusivamente le chiavi del catalogo predefinito per costruire l'elenco modificabile. Le nuove stringhe Twig, assenti da tale catalogo, rimangono invisibili.
- `TranslationController::listDomainTranslationAction()` utilizza `CoreDomainProviderDefinition`: intervenire soltanto sul percorso `mails_body` non sarebbe sufficiente.

Riferimenti principali (relativi alla root):

- `src/PrestaShopBundle/Controller/Admin/Improve/Design/MailThemeController.php`
- `src/Core/Translation/Storage/Provider/CoreCatalogueLayersProvider.php`
- `src/Core/Translation/Builder/TranslationCatalogueBuilder.php`
- `vendor/prestashop/translationtools-bundle/Translation/Extractor/TwigExtractor.php` (`extract()`, riga 62)
- `src/Core/MailTemplate/FolderThemeCatalog.php` (`listThemes()`, riga 65)

I numeri di riga si riferiscono alla working copy analizzata da Codex e possono cambiare.

## 4. Soluzione proposta

Estendere `CoreCatalogueLayersProvider` con un estrattore opzionale delle stringhe dei temi e-mail, evitando un provider dedicato e mantenendo i tre livelli esistenti: stringhe disponibili, traduzioni XLF, personalizzazioni database.

Integrare le chiavi estratte in `getDefaultCatalogue()`, dopo il caricamento del catalogo esistente, applicando gli stessi filtri e senza sovrascrivere valori già presenti. Eseguire l'estrazione soltanto quando i filtri comprendono `EmailsBody`; una richiesta per `AdminGlobal`, ad esempio, non deve enumerare i temi. Coprire entrambi i percorsi di caricamento.

### Riutilizzo dei servizi

- `prestashop.core.mail_template.theme_catalog` / `ThemeCatalogInterface::listThemes()`: recupera anche i temi registrati dai moduli tramite `actionListMailThemes`.
- `TwigExtractor` di TranslationToolsBundle: riutilizzato mediante un servizio dedicato, con ambiente Twig indipendente e una nuova istanza per file.
- `CatalogueDomainConverter::normalizeAndFilter()`: normalizza `Emails.Body` in `EmailsBody` e applica i filtri.
- Finder e provider esistenti: preservano lettura XLF, persistenza e precedenze attuali.

Non riutilizzare `LegacyModuleExtractor`, che include logiche PHP/Smarty specifiche dei moduli, né `ThemeExtractor`, destinato ai temi front office Smarty.

### Risoluzione delle risorse Twig

Non basta analizzare i layout HTML/TXT principali: vanno inclusi anche i componenti richiamati. `ThemeInterface` espone nome e layout, non la directory; `FolderThemeScanner` restituisce nomi Twig come `@MailThemes/...` e `@Modules/...`. L'estrattore esistente non segue automaticamente le dipendenze.

Proposta: usare il loader Twig configurato (`getSourceContext()`) e raccogliere le dipendenze statiche tramite AST (ereditarietà, inclusioni, importazioni pertinenti). Deduplicare le risorse e proteggersi da cicli. Non ricostruire i percorsi con `dirname()`, nomi di moduli o profondità fisse. I riferimenti dinamici, ad esempio `include variable`, sono un limite dell'analisi statica: non eseguire i template per individuarli.

Prima di creare un risolutore dedicato, verificare se PrestaShop, Symfony o Twig offrano già un meccanismo riutilizzabile. L'eventuale risolutore deve individuare le risorse, non duplicare l'estrazione delle traduzioni. Gestire in modo circoscritto gli errori di caricamento/parsing con logging diagnostico, affinché un tema non valido non blocchi tutto l'editor.

### Cache e prestazioni

Per la prima PR usare memoizzazione nella sola istanza del servizio, senza cache persistente. Analizzare ogni risorsa una volta per istanza, mantenere le chiavi indipendenti dalla lingua e creare un catalogo con la locale richiesta, applicando i filtri senza alterare il catalogo memorizzato. Una nuova istanza deve rilevare modifiche ai file e al catalogo dei temi.

La cache Twig e quella del traduttore non sostituiscono la cache dell'estrazione. Misurare l'eventuale costo del doppio parsing (risolutore ed estrattore) prima di introdurre ottimizzazioni invasive. Nessun benchmark eseguito finora.

### File coinvolti e previsti

| File | Intervento |
| --- | --- |
| `src/Core/Translation/Storage/Extractor/MailThemeExtractor.php` (nuovo, Step 1) | Coordinamento catalogo temi, risorse, estrattore e memoizzazione |
| `src/Core/Translation/Storage/Extractor/TwigTemplateResourcesResolver.php` (nuovo, Step 1) | Risoluzione delle dipendenze statiche |
| `src/Core/Translation/Storage/Provider/CoreCatalogueLayersProvider.php` | Unione delle nuove chiavi e filtro dei domini |
| `src/Core/Translation/Storage/Provider/CatalogueProviderFactory.php` | Collegamento della dipendenza |
| `src/PrestaShopBundle/Resources/config/services/bundle/translation.yml` | Registrazione dei servizi |

### Retrocompatibilità e limiti dello scope

Aggiungere eventuali dipendenze dei costruttori pubblici in coda e come opzionali. Nessun nuovo metodo obbligatorio per `ThemeInterface` o `LayoutInterface`. Preservare lo scope globale: stessa chiave, dominio e lingua condividono la traduzione tra temi. Non alterare controller, API, builder, interfaccia utente o persistenza se non necessario. Nessuna migrazione database o nuova dipendenza Composer prevista. Dopo il salvataggio rigenerare gli HTML/TXT già prodotti, secondo il flusso esistente.

Non introdurre nella stessa PR la selezione del tema nell'editor, il pulsante *Find new wordings* o una cache persistente. La raccolta delle risorse Twig è la parte architetturalmente più complessa; le stime qualitative dei quattro step sono riportate nella roadmap.

### Implementazione effettiva dello Step 1

- `TwigTemplateResourcesResolver` risolve i layout e le dipendenze statiche tramite loader e AST Twig, con deduplicazione, gestione dei cicli e logging degli errori.
- `MailThemeExtractor` enumera i temi, riutilizza l'estrattore esistente e memorizza il catalogo per istanza, restituendo un nuovo catalogo per la locale richiesta.
- `translation.yml` configura un ambiente Twig dedicato, con loader condiviso e `RawPurifiedExtension`. Una `!service_closure` e servizi `shared: false` forniscono un estrattore, un ambiente e un'estensione di traduzione nuovi per ogni file, evitando contaminazioni dei commenti e interferenze con il renderer.

Restano i limiti dei riferimenti dinamici e delle estensioni Twig personalizzate non registrate nell'ambiente dedicato. La review statica è positiva; le verifiche runtime specifiche dell'isolamento e le prestazioni restano da completare.

### Implementazione effettiva dello Step 2

- `CoreCatalogueLayersProvider` integra solo le chiavi mancanti mediante `CatalogueDomainConverter::normalizeAndFilter()`, attivando l'estrazione in base ai filtri `EmailsBody`.
- `CatalogueProviderFactory` trasmette la dipendenza opzionale al provider comune e distingue i provider `core_domain` per nome del dominio nella cache.
- La factory passa anche il nome del dominio richiesto come parametro opzionale: `supportsMailBodyTranslations()` riutilizza i filtri di `CoreDomainProviderDefinition('EmailsBody')` per riconoscere i sottodomini, senza attivare l'estrazione per domini estranei. Il controllo precedente sui filtri del catalogo resta valido per l'albero e per i domini antenati.
- `translation.yml` collega il nuovo estrattore alla factory. XLF, persistenza, scope globale e interfaccia restano invariati.

Revisione statica positiva e prime prove manuali superate (vedi sezione 2). Da valutare nello Step 4 l'eventuale inizializzazione lazy dei servizi e il costo dell'estrazione.

### Correzioni successive alla review degli Step 1 e 2

- Rimosso `$visited` da `TwigTemplateResourcesResolver::resolve()`: i lookup sono memoizzati, inclusi quelli falliti, e ogni file viene registrato in `$resources` prima di accodarne le dipendenze. Alias e cicli non causano nuove analisi della stessa risorsa. `collectDependencies()` e l'inizializzazione dei servizi restano invariati.
- Corretto il caricamento del dettaglio dei sottodomini `EmailsBody`, che potevano comparire nell'albero ma essere esclusi dal controllo sul solo valore letterale `EmailsBody`.
- Allineamento delle dipendenze eseguito dall’utente tramite `composer install`: `php composer.phar show twig/twig` conferma Twig 3.31.1, corrispondente alla versione prevista dal `composer.lock` di `develop` (in precedenza era installata la 3.27.1). Le successive prove manuali hanno avuto esito preliminare positivo, come riferito dall’utente.

Correzioni riesaminate e approvate a livello statico. Le prove manuali successive all’allineamento di Twig sono risultate preliminarmente positive; non è documentato il dettaglio dei singoli scenari manuali ripetuti. Sottodomini, reset e cicli sono coperti dai test dello Step 3, superati nell'ambiente dell'utente (esiti sotto). Nessun test automatico o PHPStan eseguito da Codex.

## 5. Piano dei test

Estendere `tests/Unit/Core/Translation/Storage/Provider/CatalogueProviderFactoryTest.php` per verificare la nuova dipendenza e la compatibilità della costruzione precedente; estendere `tests/Integration/PrestaShopBundle/Controller/Api/TranslationControllerTest.php` per verificare la presenza di una nuova stringa sia nell'albero `mails_body` sia nel dominio `EmailsBody`, nonché salvataggio e reset nello scope globale.

Aggiungere copertura per:

- layout HTML/TXT, componenti, namespace `MailThemes` e `Modules`, duplicati, cicli, errori e limiti dei riferimenti dinamici;
- temi nativi, personalizzati e forniti tramite `actionListMailThemes`;
- unione delle chiavi, filtri, assenza di scansione per domini estranei e conservazione delle traduzioni XLF/database;
- memoizzazione nella stessa istanza e rilevamento delle modifiche in una nuova istanza;
- cache della factory distinta per dominio, compatibilità dei costruttori precedenti e regressione del caricamento del dettaglio dei sottodomini `EmailsBody` (ad esempio `Emails.Body.Custom`);
- isolamento del lexer e del visitor, assenza di contaminazione dei commenti tra file omonimi, filtro `raw_purified` nei temi nativi e funzionamento della factory di servizi.

Mantenere i test esistenti di `TranslationCatalogueBuilder` e `CatalogueDomainConverter` come copertura di regressione, senza modificarli se il loro comportamento resta invariato. Eseguire inoltre la riproduzione manuale con `temp.zip`, verificare la traduzione salvata e la rigenerazione delle e-mail.

### Implementazione effettiva dello Step 3

- Esteso `tests/Unit/Core/Translation/Storage/Provider/CatalogueProviderFactoryTest.php`: riuso della factory con il costruttore precedente e cache distinta per dominio.
- Aggiunto `tests/Unit/Core/Translation/Storage/Extractor/TwigTemplateResourcesResolverTest.php`: loader e ambiente Twig simulati, memoizzazione dei lookup riusciti e falliti, alias dello stesso file e una sola analisi della risorsa.
- Aggiunto `tests/Integration/PrestaShopBundle/Translation/Extractor/TwigTemplateResourcesResolverTest.php`: parser e loader reali, ereditarietà, include tag/funzione con lista di alternative, embed, trait, macro, duplicati, ciclo, espressioni dinamiche ignorate e sorgenti non valide o prive di file.
- Aggiunto `tests/Integration/PrestaShopBundle/Translation/Extractor/MailThemeExtractorTest.php`: servizi Twig configurati, hook che aggiunge un tema di modulo, HTML/TXT e componenti, sottodomini e domini estranei, isolamento di lexer/visitor, commenti di file omonimi, `raw_purified`, cataloghi indipendenti tra locali, memoizzazione e nuove istanze, preservazione dei livelli XLF/database e costruttore precedente del provider.
- Esteso `tests/Integration/PrestaShopBundle/Controller/Api/TranslationControllerTest.php`: albero e dettaglio, inclusi i sottodomini, ricerca, salvataggio, persistenza tra richieste e reset con scope globale. Il test aggiunge un file con nome univoco a `modern/core`, lo rimuove in `finally` e pulisce le sole traduzioni con chiavi univoche create dal test.

Le fixture permanenti sono in `tests/Resources/mail_themes/translation_extraction/` (16 piccoli file Twig/XLF). Non dipendono da `_note/`, dal tema manuale `temp` o dal modulo dimostrativo `test_email`. I test che aggiungono o modificano file lavorano su copie in directory temporanee, tranne il singolo file API in `modern`, sempre rimosso al termine. Non è stato modificato codice applicativo.

Comandi da eseguire dalla root, dopo aver predisposto shop/database e utente della suite di integrazione esistente:

```bash
php vendor/bin/phpunit -c tests/Unit/phpunit.xml --filter 'TwigTemplateResourcesResolverTest|CatalogueProviderFactoryTest|CatalogueDomainConverterTest|TranslationCatalogueBuilderTest' tests/Unit/Core/Translation
php vendor/bin/phpunit -c tests/Integration/phpunit.xml --filter 'TwigTemplateResourcesResolverTest|MailThemeExtractorTest|TranslationControllerTest'
```

La suite di integrazione richiede anche scrittura in `mails/themes/modern/core` e nelle directory temporanee. Eseguirla sull'installazione di test, secondo il bootstrap già previsto dal repository. La revisione statica ha verificato firme, percorsi, asserzioni e pulizia delle fixture; gli esiti dell'esecuzione dell'utente sono riportati sotto. Restano da valutare le prestazioni. Step 4 non avviato.

### Prima esecuzione e correzione del test API (05/12/2026)

Esiti riportati dall'utente: test unitari **24 test, 72 asserzioni, nessun fallimento**; test di integrazione **29 test, 101 asserzioni, 1 fallimento e 2 warning**.

Il fallimento in `TranslationControllerTest::testNewMailThemeWordingsCanBeListedSavedAndResetGlobally()` e i due warning derivano dall'accesso a `tree` senza l'involucro `data` della risposta GET. Corretta l'asserzione in `$tree['data']['tree']['total_translations']`; corretto anche `getMailThemeMessage()` per estrarre il catalogo da `$response['data']` prima delle asserzioni su metadati e messaggi. Le risposte POST di salvataggio/reset sono mappe dirette e restano invariate. Nessuna modifica applicativa o alle deprecazioni preesistenti.

Le due correzioni sono state approvate e riesaminate staticamente. La successiva riesecuzione dell'utente ha confermato anche le asserzioni successive al precedente punto di fallimento.

### Risultati complessivi dello Step 3 (05/12/2026)

Esiti comunicati dall'utente dopo la correzione del test API:

| Suite | Test superati | Asserzioni |
| --- | --- | --- |
| Unitari | 24/24 | 72 |
| Integrazione | 29/29 | 153 |

Nessun fallimento, errore o warning. Deprecazioni PHPUnit preesistenti invariate. Codex non ha eseguito test o PHPStan. Lo Step 3 è approvato dopo il completamento dei controlli; Step 4 non avviato.

### PHPStan e standard di codifica — comandi per l'utente

Dalla root del repository, in PowerShell, selezionare i soli file PHP applicativi e di test modificati rispetto a `upstream/develop`, incluse le modifiche locali ai file tracciati:

```powershell
$changedPhp = @(git diff --name-only --diff-filter=ACMR upstream/develop -- src tests | Where-Object { $_ -match '\.php$' })
$changedPhp
if ($changedPhp.Count -eq 0) { throw 'Nessun file PHP modificato selezionato.' }

php -d memory_limit=-1 vendor/bin/phpstan analyse -c phpstan.neon.dist @changedPhp
php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --dry-run --diff --path-mode=intersection --using-cache=no @changedPhp

php bin/console lint:yaml src/PrestaShopBundle/Resources/config/services/bundle/translation.yml --parse-tags
```

PHPStan mantiene livello, bootstrap, esclusioni e baseline del progetto; i percorsi espliciti limitano i file analizzati. PHP CS Fixer usa le regole native in modalità di sola verifica. Il controllo YAML riprende `lint:yaml --parse-tags` dalla CI, limitandolo al servizio modificato. La selezione Git non include file non tracciati: al momento tutti i file PHP interessati sono tracciati. Non rigenerare le baseline.

Lo script Composer `twig` verifica le viste del Back Office, che non sono state modificate: non è necessario eseguirlo per questo intervento. Le fixture Twig dell'estrattore includono sorgenti intenzionalmente non valide e non vanno sottoposte indiscriminatamente a lint o formattazione. Questi comandi sono stati eseguiti dall’utente con esito positivo (vedi risultati sotto).

### Risultati dei controlli di qualità (05/12/2026)

| Controllo | Esito |
| --- | --- |
| PHPStan (`phpstan.neon.dist`, `--no-progress`) | `[OK] No errors` |
| PHP CS Fixer 3.54.0, PHP 8.1.25, modalità `--dry-run` | 9/9 file analizzati, 0 da correggere |
| Lint YAML (`translation.yml`, `--parse-tags`) | `[OK] All 1 YAML files contain valid syntax.` |

I controlli sono stati eseguiti dall’utente. La versione PHP utilizzata per PHPStan non è stata confermata; PHP 8.1.25 è documentata dall’output di PHP CS Fixer. Nessuna correzione automatica applicata. Lo Step 3 è approvato; lo Step 4 resta da avviare. Le verifiche definitive dopo lo Step 4 rimangono previste.

## 6. Roadmap e avanzamento

Le attività operative, la risoluzione del problema, la preparazione e apertura della issue, la rinomina del branch e la pubblicazione della PR sono gestite nel file [ROADMAP.md](ROADMAP.md), da aggiornare durante il lavoro. Gli Step 1, 2 e 3 richiedono revisione statica e approvazione prima di procedere; la revisione personale completa è riservata allo Step 4. I test e i controlli saranno eseguiti dall’utente, non da Codex.

**Stato delle evidenze:** Step 1 e Step 2 approvati. Le prime prove manuali riportate dall’utente confermano rilevamento, salvataggio, persistenza e rigenerazione delle traduzioni; ulteriori prove manuali con Twig 3.31.1 hanno avuto esito preliminare positivo. Lo Step 3 è implementato, riesaminato staticamente e approvato; l'utente conferma unitari 24/24 (72 asserzioni) e integrazione 29/29 (153 asserzioni), senza fallimenti, errori o warning, con deprecazioni PHPUnit invariate. PHPStan, PHP CS Fixer e lint YAML superati; le prestazioni restano da verificare. Nessun test automatico, PHPStan o benchmark eseguito da Codex. Step 4 non avviato. Issue e PR non ancora aperte secondo quanto documentato.

La documentazione `_note/` e il tema `mails/themes/temp/` possono essere tracciati temporaneamente; archiviare la documentazione, `temp.zip` e `test_email.zip` fuori dal repository, eliminare entrambe le cartelle e ripristinare eventuali modifiche di prova ai temi nativi prima dello squash finale. Conservare le fixture necessarie ai test automatici.

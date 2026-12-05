// TODO <cnc> ===== traduzioni template email =====
// Prima dello squash finale e della pubblicazione della PR eliminare:
// - cartella `_note/`
// - cartella `mails/themes/temp/`

# PrestaShop — Traduzioni dei temi e-mail

**Stato (05/12/2026): IN CORSO — Step 1 implementato e revisionato staticamente; Step 2 da avviare. Test e verifiche runtime ancora da eseguire.**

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

**Risultato attuale:** le stringhe nuove non compaiono nell'editor, mentre quelle del dizionario sono disponibili.

**Risultato atteso:** tutte le nuove stringhe traducibili dei temi e-mail disponibili devono poter essere cercate, modificate e salvate tramite l'editor esistente.

### Verifiche ulteriori

Ripetere la prova aggiungendo un nuovo layout direttamente in `modern` e aggiungendo una stringa a un layout nativo esistente (`modern` o `classic`). L'analisi statica prevede lo stesso risultato negativo; queste prove a runtime non sono ancora documentate. Svuotare la cache non risolve l'assenza del meccanismo di estrazione.

## 3. Analisi tecnica di Codex

### Flusso attuale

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

Restano i limiti dei riferimenti dinamici e delle estensioni Twig personalizzate non registrate nell'ambiente dedicato. L'integrazione nel provider non è ancora avvenuta. La review statica è positiva; la compatibilità runtime e le prestazioni devono ancora essere verificate.

## 5. Piano dei test

Estendere `tests/Unit/Core/Translation/Storage/Provider/CatalogueProviderFactoryTest.php` per verificare la nuova dipendenza e la compatibilità della costruzione precedente; estendere `tests/Integration/PrestaShopBundle/Controller/Api/TranslationControllerTest.php` per verificare la presenza di una nuova stringa sia nell'albero `mails_body` sia nel dominio `EmailsBody`, nonché salvataggio e reset nello scope globale.

Aggiungere copertura per:

- layout HTML/TXT, componenti, namespace `MailThemes` e `Modules`, duplicati, cicli, errori e limiti dei riferimenti dinamici;
- temi nativi, personalizzati e forniti tramite `actionListMailThemes`;
- unione delle chiavi, filtri, assenza di scansione per domini estranei e conservazione delle traduzioni XLF/database;
- memoizzazione nella stessa istanza e rilevamento delle modifiche in una nuova istanza;
- isolamento del lexer e del visitor, assenza di contaminazione dei commenti tra file omonimi, filtro `raw_purified` nei temi nativi e funzionamento della factory di servizi.

Mantenere i test esistenti di `TranslationCatalogueBuilder` e `CatalogueDomainConverter` come copertura di regressione, senza modificarli se il loro comportamento resta invariato. Eseguire inoltre la riproduzione manuale con `temp.zip`, verificare la traduzione salvata e la rigenerazione delle e-mail.

## 6. Roadmap e avanzamento

Le attività operative, la risoluzione del problema, la preparazione e apertura della issue, la rinomina del branch e la pubblicazione della PR sono gestite nel file [ROADMAP.md](ROADMAP.md), da aggiornare durante il lavoro. Ogni step richiede una verifica personale del codice prodotto da Codex e approvazione esplicita prima di procedere al successivo. I test e i controlli saranno eseguiti dall’utente, non da Codex.

**Stato delle evidenze:** prova manuale sul tema `temp` riportata dall'utente; analisi del codice svolta staticamente da Codex. Contenuto del template verificato direttamente nello ZIP durante la redazione di questa nota. Step 1 implementato da Codex (due nuove classi e modifica a `translation.yml`), committato, ribasato e trasferito secondo quanto confermato dall’utente. Le correzioni successive sono state revisionate staticamente con esito positivo; lo Step 2 è da avviare. Restano da confermare l’approvazione personale dell’utente, il commit delle correzioni e la compatibilità runtime con le dipendenze di `develop`. Nessun test automatico o benchmark risulta eseguito. Issue e PR non ancora documentate come aperte.

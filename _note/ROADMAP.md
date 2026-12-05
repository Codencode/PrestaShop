# Roadmap — Traduzioni dei temi e-mail

**Stato (05/12/2026): Step 1, Step 2 e Step 3 approvati. Test eseguiti dall'utente: unitari 24/24 (72 asserzioni), integrazione 29/29 (153 asserzioni), nessun fallimento, errore o warning. Deprecazioni PHPUnit invariate. PHPStan, PHP CS Fixer e lint YAML superati. Nessun test eseguito da Codex; Step 4 non avviato.**

## Riferimenti

- Root iniziale (analisi su 9.2.2): `D:/cms/Prestashop/_Github/PrestaShop-dev-9.2`
- Root attuale: `D:/cms/Prestashop/_Github/PrestaShop-dev`
- Base del branch: `upstream/develop`
- Branch provvisorio: `fix-mail-theme-translation-extraction`
- Branch remoto provvisorio: [GitHub](https://github.com/Codencode/PrestaShop/tree/fix-mail-theme-translation-extraction)
- Branch definitivo: `<ID-issue>-fix-mail-theme-translation-extraction`
- Issue: da aprire (numero e link da registrare)
- PR: da creare (numero e link da registrare)
- Branch di destinazione previsto: `develop` (da confermare con i maintainer se necessario)
- Analisi tecnica: [README.md](README.md)
- Tema di prova: [temp.zip](temp.zip)
- Modulo dimostrativo per le verifiche QA della PR: [test_email.zip](test_email.zip)

## 1. Analisi e preparazione

- [x] Creare il tema `temp` con il nuovo layout `deliverd`.
- [x] Riprodurre il problema e verificare che le stringhe già presenti nel dizionario siano traducibili.
- [x] Individuare la causa mediante analisi statica e definire una proposta tecnica.
- [x] Creare il branch provvisorio.
- [x] Committare lo Step 1, eseguire il rebase su `upstream/develop` e trasferire il branch nel nuovo repository locale.
- [x] Registrare il percorso della nuova root.
- [ ] Verificare che il tema `temp` sia presente nel nuovo repository e che le cartelle di lavoro siano tracciabili temporaneamente da Git.
- [ ] Verificare il rebase e il diff rispetto a `upstream/develop`.
- [x] Allineare Twig alla versione prevista dal `composer.lock` di `develop` (3.31.1).
- [x] Riprodurre il problema anche su un tema nativo e verificare su `develop` (prove manuali riportate dall’utente).

La documentazione di lavoro (`_note/README.md`, `_note/ROADMAP.md`, `_note/temp.zip`, `_note/test_email.zip`) e il tema di prova (`mails/themes/temp/`) possono essere tracciati e committati temporaneamente durante lo sviluppo. Rimuovere, se presenti, le relative esclusioni da `.git/info/exclude`, senza modificare il `.gitignore` del core. Entrambe le cartelle devono essere eliminate dal branch prima dello squash finale e della pubblicazione della PR, dopo aver archiviato la documentazione, `temp.zip` e `test_email.zip` fuori dal repository.

## 2. Risoluzione del problema

L'implementazione viene suddivisa in quattro step. Al termine degli Step 1, 2 e 3 si effettua una revisione statica; la revisione personale completa dell'utente è riservata allo Step 4. Seguire l'analisi tecnica del [README.md](README.md).

| Step | Attività | Complessità stimata | Stato |
| --- | --- | --- | --- |
| 1 | Estrazione delle traduzioni e dipendenze Twig | Alta | Completato; verifiche runtime specifiche ancora da eseguire |
| 2 | Integrazione con il core | Media | Completato; revisione statica e prove manuali positive |
| 3 | Implementazione dei test automatici | Medio-alta | Completato e approvato; test e controlli di qualità superati |
| 4 | Revisione complessiva e retrocompatibilità | Media | Da avviare |

Le complessità sono stime qualitative. L'utente ha eseguito i test durante lo Step 3, con riesecuzione positiva dopo la correzione descritta sotto. Le verifiche definitive restano previste dopo i quattro step.

### Step 1 — Estrazione delle traduzioni

- [x] Verificare la disponibilità di componenti riutilizzabili.
- [x] Implementare il risolutore delle dipendenze Twig, includendo i componenti richiamati dai layout.
- [x] Implementare l'estrattore delle stringhe dei temi e-mail nativi, personalizzati e forniti dai moduli.
- [x] Revisione statica dei file e della configurazione dei servizi con esito positivo.
- [x] Verificare staticamente la compatibilità con Twig e le altre dipendenze di `develop`.
- [x] Approvare lo Step 1 a livello di revisione statica per procedere allo Step 2 (verifica personale rinviata allo Step 4).

#### Correzioni della review dello Step 1 (05/12/2026)

- [x] Isolare l'ambiente Twig di estrazione dal renderer, mantenendo il loader e il servizio del catalogo temi esistenti.
- [x] Registrare `RawPurifiedExtension`: il filtro `raw_purified`, usato da `backoffice_account.html.twig` in `modern` e `classic`, mancava nell'ambiente dedicato.
- [x] Evitare la contaminazione dei commenti tra file omonimi: il lexer di TranslationToolsBundle accumula commenti e non espone un reset. Una factory Symfony (`!service_closure`) fornisce per ogni file un estrattore esistente nuovo, con ambiente Twig ed estensione di traduzione non condivisi.
- [x] Preservare doppio parsing e memoizzazione, senza modificare TranslationToolsBundle o duplicare la logica di estrazione.
- [ ] Verificare a runtime le correzioni, inclusi i metadati dei commenti di file omonimi e i due temi nativi.

Le correzioni sono implementate e riesaminate staticamente; nessun test o PHPStan eseguito. Lo Step 1 è approvato a livello statico; l'integrazione dello Step 2 è descritta sotto. La revisione personale è rinviata allo Step 4. Resta da confermare l'inclusione delle correzioni nel commit `STEP 1` (eventualmente tramite amend). Restano i limiti dell'analisi statica (riferimenti dinamici) e la registrazione esplicita di eventuali ulteriori estensioni Twig personalizzate.

### Step 2 — Integrazione con il core

- [x] Integrare l'estrattore in `CoreCatalogueLayersProvider`, coprendo entrambi i percorsi di caricamento.
- [x] Adeguare la factory e la configurazione dei servizi.
- [x] Preservare retrocompatibilità, scope globale, XLF e traduzioni utente, evitando scansioni per domini estranei.
- [x] Revisionare staticamente il codice e il diff dello Step 2.
- [x] Approvare lo Step 2 a livello di revisione statica e per gli scenari manuali verificati.

L'integrazione aggiunge soltanto chiavi mancanti al catalogo predefinito, riutilizzando `CatalogueDomainConverter::normalizeAndFilter()`. I filtri del provider devono comprendere `EmailsBody` prima di avviare l'estrazione. Le dipendenze aggiunte ai costruttori sono opzionali e in coda; lettura XLF, persistenza e scope globale restano invariati.

Corretto anche il riutilizzo dei provider `core_domain`: la chiave di cache della factory include ora il nome del dominio, evitando di applicare i filtri di un dominio precedente sulla stessa istanza. Lo Step 2 è approvato; i test implementati nello Step 3 sono stati superati nell'ambiente dell'utente.

#### Verifiche manuali (05/12/2026)

| Scenario | Senza modifica | Con modifica |
| --- | --- | --- |
| Nuove stringhe nel tema personalizzato `temp` | Non disponibili | Disponibili |
| Nuovo layout `deliverd` in `modern` | Non disponibili | Disponibili |
| Nuova stringa in un layout esistente di `modern` | Non disponibile | Disponibile |

Sul branch di lavoro l'utente ha verificato con esito positivo anche la ricerca, il salvataggio, la persistenza dopo il ricaricamento, la rigenerazione delle e-mail tradotte e il funzionamento delle traduzioni preesistenti. Reset, temi forniti dai moduli e diversi casi limite sono coperti dai test automatici dello Step 3. Restano da valutare le prestazioni e le eventuali regressioni nelle verifiche definitive. Ripristinare eventuali modifiche dimostrative a `modern` prima della PR.

#### Verifica manuale aggiuntiva con il modulo `test_email` (05/12/2026)

- [x] Aggiungere `_note/test_email.zip`, modulo dimostrativo che registra un layout e-mail tramite `actionListMailThemes`.
- [x] Effettuare una prima prova manuale di traduzione del layout fornito dal modulo (esito preliminare positivo riferito dall'utente, con la versione precedente).
- [x] Semplificare il modulo: mantenere soltanto il layout `modern`, eliminare `classic`, `getContent()`, il form e la logica di invio.
- [x] Verificare manualmente il funzionamento del modulo semplificato (esito positivo confermato dall’utente).
- [ ] Documentare il dettaglio delle singole verifiche di ricerca, salvataggio, persistenza e rigenerazione per `modern`, se necessario nelle verifiche definitive; confrontare il comportamento senza la correzione.

Il modulo resta materiale per le verifiche manuali; sarà allegato direttamente alla PR e richiamato nella sezione **How to test**, specificando che supporta soltanto `modern` e che non occorre inviare e-mail. I test automatici rimangono autonomi.

#### Correzioni successive alla review degli Step 1 e 2 (05/12/2026)

- [x] Supportare i sottodomini `EmailsBody` anche nel caricamento del dettaglio, passando il nome del dominio al provider come parametro opzionale e riutilizzando i filtri di `CoreDomainProviderDefinition`.
- [x] Rimuovere `$visited` dal resolver, verificando staticamente che memoizzazione dei lookup e registrazione anticipata delle risorse mantengano deduplicazione e protezione dai cicli.
- [x] Mantenere invariati `collectDependencies()`, inizializzazione dei servizi e cartelle temporanee.
- [x] Approvare le due correzioni dopo la revisione statica.
- [x] Allineare le dipendenze locali tramite `composer install`: `php composer.phar show twig/twig` conferma Twig 3.31.1, come previsto dal lock di `develop` (precedentemente 3.27.1).
- [x] Effettuare una prima verifica manuale dopo l’allineamento di Twig (esito preliminare positivo riferito dall’utente).
- [ ] Confermare puntualmente il caricamento, salvataggio e persistenza delle traduzioni del sottodominio `Emails.Body.Custom`, se non già verificati nelle ultime prove.

Le dipendenze non sono state aggiornate durante le correzioni di Codex; l’allineamento è stato effettuato successivamente dall’utente. Nessun test automatico o PHPStan eseguito da Codex. Cicli e sottodomini sono coperti dai test dello Step 3, superati nell'ambiente dell'utente.

### Step 3 — Test automatici

- [x] Implementare i test unitari.
- [x] Implementare i test di integrazione.
- [x] Coprire la regressione della cache della factory per singolo dominio, il caricamento del dettaglio dei sottodomini `EmailsBody`, l’isolamento del lexer/visitor, i commenti dei file omonimi e `raw_purified`.
- [x] Usare fixture autonome, senza dipendere da `_note/` o dal tema di riproduzione manuale.
- [x] Predisporre i comandi per l'esecuzione dei test (README, sezione 5).
- [x] Revisionare staticamente i test creati da Codex, la copertura e le asserzioni.
- [x] Approvare lo Step 3 dopo la revisione statica e il superamento dei controlli.

Creati tre file PHPUnit (resolver unitario, resolver con Twig reale, estrattore con servizi del kernel) e 16 fixture Twig/XLF sotto `tests/Resources/mail_themes/translation_extraction/`. Estesi i test esistenti della factory e delle API. Il test API usa un file univoco aggiunto temporaneamente a `modern`, con rimozione in `finally` e pulizia delle traduzioni generate. Nessun codice applicativo modificato durante lo Step 3. Test, PHPStan, commit e push non eseguiti da Codex; esiti positivi dell'utente riportati sotto. Le prestazioni restano da valutare. Step 4 non avviato.

#### Prima esecuzione e correzioni del test API (05/12/2026)

- [x] Registrare gli esiti riportati dall'utente: unitari 24 test / 72 asserzioni, nessun fallimento; integrazione 29 test / 101 asserzioni, 1 fallimento e 2 warning.
- [x] Individuare la causa del fallimento e dei due warning: accesso errato alla struttura JSON dell'albero nel test, senza l'involucro `data`.
- [x] Applicare le due correzioni approvate in `TranslationControllerTest.php`: totale in `$tree['data']['tree']['total_translations']` ed estrazione del catalogo da `$response['data']` in `getMailThemeMessage()`.
- [x] Riesaminare staticamente le due modifiche, mantenendo invariate le asserzioni sulle mappe dirette delle API POST, il codice applicativo e le deprecazioni preesistenti.
- [x] Rieseguire i test nell'ambiente dell'utente e confermare anche le asserzioni successive al primo fallimento (29/29 test di integrazione, 153 asserzioni).

Gli esiti sopra precedono la correzione; nessuna nuova esecuzione effettuata da Codex. L'approvazione iniziale riguardava esclusivamente le due correzioni; lo Step 3 è stato successivamente approvato dopo i controlli riportati sotto. Lo Step 4 non è avviato.

#### Risultati complessivi e controlli da eseguire (05/12/2026)

- [x] Registrare gli esiti complessivi comunicati dall'utente: unitari **24/24, 72 asserzioni**; integrazione **29/29, 153 asserzioni**; nessun fallimento, errore o warning; deprecazioni PHPUnit invariate.
- [x] Documentare nel README i comandi PowerShell per selezionare i file PHP modificati rispetto a `upstream/develop` ed eseguire PHPStan e PHP CS Fixer con le configurazioni native, senza applicare correzioni automatiche.
- [x] Documentare il controllo YAML limitato a `translation.yml`, mantenendo `--parse-tags` come nella CI.
- [x] Eseguire PHPStan con `phpstan.neon.dist`: nessun errore.
- [x] Eseguire PHP CS Fixer 3.54.0 con PHP 8.1.25, in modalità `--dry-run`: 9/9 file analizzati, 0 da correggere.
- [x] Eseguire il lint YAML di `translation.yml` con `--parse-tags`: sintassi valida.

I controlli sono stati eseguiti dall’utente con esito positivo. La versione PHP utilizzata per PHPStan non è confermata; PHP 8.1.25 è documentata per PHP CS Fixer. Nessuna correzione automatica applicata. Le prestazioni restano da valutare. Step 3 approvato; Step 4 non avviato.

### Step 4 — Revisione complessiva

- [ ] Verificare la coerenza architetturale.
- [ ] Valutare mediante analisi statica eventuali regressioni e criticità.
- [ ] Valutare la complessità delle modifiche e riesaminare il diff, inclusa l’eventuale inizializzazione lazy dell’estrattore.
- [ ] Verificare personalmente tutto il codice creato e modificato durante gli Step 1, 2 e 3, inclusi i test.
- [ ] Revisionare personalmente il diff complessivo rispetto a `upstream/develop`.
- [ ] Approvare l'implementazione finale prima delle verifiche finali.

### Verifiche finali (eseguite da noi)

- [ ] Eseguire i test automatici.
- [ ] Eseguire PHPStan e gli altri controlli pertinenti.
- [x] Verificare manualmente ricerca, salvataggio, persistenza e rigenerazione delle e-mail (prime prove positive dopo lo Step 2).
- [ ] Verificare il reset delle traduzioni e ripetere le prove manuali dopo le eventuali correzioni finali.
- [ ] Verificare l'assenza di regressioni negli altri domini e valutare le prestazioni.

**Modalità operativa:** Codex deve procedere uno step alla volta, fornire un riepilogo sintetico delle modifiche e delle criticità al termine di ogni step e attendere l'approvazione dello step a seguito della revisione statica prima di passare al successivo. La revisione personale completa del codice da parte dell'utente e l'approvazione definitiva dell'implementazione avvengono nello Step 4, prima delle verifiche finali. Deve scrivere i test ma non eseguirli, né avviare PHPStan o altri strumenti di verifica. Non deve eseguire commit, push, rinominare il branch o aprire issue e PR autonomamente. Il tema `temp` non deve essere modificato da Codex; può essere tracciato temporaneamente durante lo sviluppo, ma non deve essere incluso nella PR finale.

## 3. Creazione e apertura della issue GitHub

- [ ] Preparare il testo della issue in inglese (contesto, versione, passi di riproduzione, risultato attuale e atteso).
- [ ] Allegare `temp.zip` alla issue, spiegando che è una copia di `modern` con il nuovo layout `temp/core/deliverd.html.twig`.
- [ ] Inserire un esempio concreto di traduzione, con eventuali screenshot prima/dopo realmente acquisiti.
- [ ] Aprire/pubblicare la issue su GitHub e riportare numero e link nei riferimenti.
- [ ] Definire con i maintainer, se necessario, la classificazione e il branch di destinazione della PR.

### Esempio da includere nella issue

1. Estrarre `temp.zip` in `mails/themes/`.
2. Aprire `Design > Tema Email > Traduci e-mails` e selezionare l'italiano.
3. Cercare `Your order has been delivered!` (dominio `Emails.Body`).
4. Prima della correzione, la stringa non compare. Dopo la correzione, deve essere possibile impostare e salvare, ad esempio, `Il tuo ordine è stato consegnato!`.
5. Rigenerare le e-mail nella lingua italiana e verificare che il layout `deliverd` contenga la traduzione salvata.

L'utente ha confermato il funzionamento della ricerca, del salvataggio e della rigenerazione delle e-mail tradotte dopo la correzione; acquisire eventuali screenshot reali per documentare l'esempio specifico. L'archivio è materiale di riproduzione da allegare alla issue; può essere committato temporaneamente nella cartella `_note/`, ma non deve comparire nel commit definitivo.

## 4. Rinomina del branch

- [ ] Dopo l'apertura della issue, rinominare il branch aggiungendo l'ID come prefisso.
- [ ] Aggiornare i riferimenti in questa roadmap.

```bash
git branch -m fix-mail-theme-translation-extraction XXXXX-fix-mail-theme-translation-extraction
```

Sostituire `XXXXX` con l'ID effettivo della issue. Il comando rinomina il branch locale; poiché il branch provvisorio è già pubblicato su GitHub, pubblicare anche il nuovo nome e aggiornare i riferimenti remoti. Rimuovere il vecchio branch remoto solo dopo verifica.

## 5. Creazione e pubblicazione della PR

- [ ] Confermare che la soluzione e i test siano pronti e che il branch sia basato sulla destinazione concordata.
- [ ] Preparare i commit di sviluppo.
- [ ] Ripristinare eventuali modifiche dimostrative ai template nativi `modern`/`classic`, preservando le fixture necessarie ai test.
- [ ] Dopo le verifiche finali, archiviare fuori dal repository la documentazione aggiornata, `temp.zip` e `test_email.zip`, conservando una copia per la review della PR.
- [ ] Eliminare le cartelle `_note/` e `mails/themes/temp/` dal branch e registrare la rimozione in Git; mantenere le fixture dei test automatici necessarie.
- [ ] Eseguire lo squash di tutti i commit di sviluppo in un unico commit finale con messaggio in inglese.
- [ ] Verificare che il diff finale rispetto a `upstream/develop` non contenga le cartelle `_note/`, `mails/themes/temp/` o altri file temporanei.
- [ ] Pubblicare il branch rinominato.
- [ ] Creare e pubblicare la PR collegandola alla issue (ad esempio `Fixes #XXXXX`).
- [ ] Richiamare nella PR l'archivio allegato alla issue e l'esempio di traduzione; riportare gli esiti reali delle verifiche.
- [ ] Allegare direttamente alla PR il modulo dimostrativo `test_email.zip`, senza includerlo nel commit definitivo.
- [ ] Inserire nella sezione **How to test** della PR le istruzioni per verificare le traduzioni dei layout e-mail forniti dai moduli tramite `actionListMailThemes`, utilizzando il modulo allegato; specificare il supporto esclusivo a `modern` e l’assenza di invio e-mail (procedura nel README, sezione 2).
- [ ] Registrare numero e link della PR, verificare le GitHub Actions e gestire la review fino al merge.

Aggiornare le caselle soltanto quando le attività sono effettivamente completate. La issue può essere aperta anche prima di completare la soluzione, se serve concordare lo scope.

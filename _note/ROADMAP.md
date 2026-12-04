# Roadmap — Traduzioni dei temi e-mail

**Stato (04/12/2026): Step 1 implementato, committato e trasferito su develop; review manuale da completare.**

## Riferimenti

- Root iniziale (analisi su 9.2.2): `D:/cms/Prestashop/_Github/PrestaShop-dev-9.2`
- Root attuale: da registrare (nuovo repository locale)
- Base del branch: `upstream/develop`
- Branch provvisorio: `fix-mail-theme-translation-extraction`
- Branch definitivo: `<ID-issue>-fix-mail-theme-translation-extraction`
- Issue: da aprire (numero e link da registrare)
- PR: da creare (numero e link da registrare)
- Branch di destinazione previsto: `develop` (da confermare con i maintainer se necessario)
- Analisi tecnica: [README.md](README.md)
- Tema di prova: [temp.zip](temp.zip)

## 1. Analisi e preparazione

- [x] Creare il tema `temp` con il nuovo layout `deliverd`.
- [x] Riprodurre il problema e verificare che le stringhe già presenti nel dizionario siano traducibili.
- [x] Individuare la causa mediante analisi statica e definire una proposta tecnica.
- [x] Creare il branch provvisorio.
- [x] Committare lo Step 1, eseguire il rebase su `upstream/develop` e trasferire il branch nel nuovo repository locale.
- [ ] Registrare il percorso della nuova root.
- [ ] Verificare che il tema `temp` sia presente ed escluso localmente da Git nel nuovo repository.
- [ ] Verificare il rebase, il diff rispetto a `upstream/develop` e l’allineamento delle dipendenze Composer.
- [ ] Riprodurre il problema anche su un tema nativo e verificare su `develop`.

Il tema di prova deve restare fuori dalla PR: aggiungere `/mails/themes/temp/` a `.git/info/exclude` (non modificare il `.gitignore` del core). Verificare con `git status`.

## 2. Risoluzione del problema

L'implementazione viene suddivisa in quattro step, da completare e revisionare singolarmente prima di procedere al successivo. Seguire l'analisi tecnica del [README.md](README.md).

### Step 1 — Estrazione delle traduzioni

- [ ] Verificare la disponibilità di componenti riutilizzabili.
- [x] Implementare il risolutore delle dipendenze Twig, includendo i componenti richiamati dai layout.
- [x] Implementare l'estrattore delle stringhe dei temi e-mail nativi, personalizzati e forniti dai moduli.
- [ ] Verificare personalmente il codice creato da Codex (classi, diff e configurazione dei servizi).
- [ ] Verificare la compatibilità con Twig e le altre dipendenze di `develop`.
- [ ] Approvare esplicitamente lo Step 1 prima di passare allo Step 2.

### Step 2 — Integrazione con il core

- [ ] Integrare l'estrattore in `CoreCatalogueLayersProvider`, coprendo entrambi i percorsi di caricamento.
- [ ] Adeguare la factory e la configurazione dei servizi.
- [ ] Preservare retrocompatibilità, scope globale, XLF e traduzioni utente, evitando scansioni per domini estranei.
- [ ] Verificare personalmente il codice creato da Codex e il diff dello Step 2.
- [ ] Approvare esplicitamente lo Step 2 prima di passare allo Step 3.

### Step 3 — Test automatici

- [ ] Implementare i test unitari.
- [ ] Implementare i test di integrazione.
- [ ] Predisporre i comandi per l'esecuzione dei test.
- [ ] Verificare personalmente il codice dei test creati da Codex, la copertura e le asserzioni.
- [ ] Approvare esplicitamente lo Step 3 prima di passare allo Step 4.

### Step 4 — Revisione complessiva

- [ ] Verificare la coerenza architetturale.
- [ ] Valutare mediante analisi statica eventuali regressioni e criticità.
- [ ] Valutare la complessità delle modifiche e riesaminare il diff.
- [ ] Revisionare personalmente tutto il codice creato e modificato, incluso il diff complessivo rispetto a `upstream/develop`.
- [ ] Approvare l'implementazione finale prima delle verifiche finali.

### Verifiche finali (eseguite da noi)

- [ ] Eseguire i test automatici.
- [ ] Eseguire PHPStan e gli altri controlli pertinenti.
- [ ] Verificare manualmente ricerca, salvataggio, reset e rigenerazione delle e-mail con `temp`.
- [ ] Verificare l'assenza di regressioni negli altri domini e valutare le prestazioni.

**Modalità operativa:** Codex deve procedere uno step alla volta, fornire un riepilogo sintetico delle modifiche e delle criticità al termine di ogni step e attendere la review manuale del codice da parte dell’utente e la sua approvazione esplicita prima di passare al successivo. Deve scrivere i test ma non eseguirli, né avviare PHPStan o altri strumenti di verifica. Non deve eseguire commit, push, rinominare il branch o aprire issue e PR autonomamente. Il tema `temp` non deve essere modificato né incluso nella PR.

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

L'esito dopo la correzione è atteso, non ancora verificato. L'archivio è materiale di riproduzione da allegare alla issue, non un file da committare nel core.

## 4. Rinomina del branch

- [ ] Dopo l'apertura della issue, rinominare il branch aggiungendo l'ID come prefisso.
- [ ] Aggiornare i riferimenti in questa roadmap.

```bash
git branch -m fix-mail-theme-translation-extraction XXXXX-fix-mail-theme-translation-extraction
```

Sostituire `XXXXX` con l'ID effettivo della issue. Il comando è pensato per il branch locale, prima della pubblicazione remota.

## 5. Creazione e pubblicazione della PR

- [ ] Confermare che la soluzione e i test siano pronti e che il branch sia basato sulla destinazione concordata.
- [ ] Verificare che `temp` e altri file locali di prova non siano inclusi nel diff; mantenere le fixture dei test automatici necessarie.
- [ ] Preparare i commit e pubblicare il branch rinominato.
- [ ] Creare e pubblicare la PR collegandola alla issue (ad esempio `Fixes #XXXXX`).
- [ ] Richiamare nella PR l'archivio allegato alla issue e l'esempio di traduzione; riportare gli esiti reali delle verifiche.
- [ ] Registrare numero e link della PR, verificare le GitHub Actions e gestire la review fino al merge.

Aggiornare le caselle soltanto quando le attività sono effettivamente completate. La issue può essere aperta anche prima di completare la soluzione, se serve concordare lo scope.

// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### ROADMAP - ALLA FINE ELIMINARE TUTTA LA CARTELLA

# Roadmap

## Obiettivo

Preparare una PR per `develop` che suddivida la rigenerazione delle miniature BO in batch AJAX sequenziali, con avanzamento e interruzione, preservando eliminazione preventiva, CQRS sincrono e CLI.

## Ripresa in una nuova chat

Prima di sviluppare, leggere **tutti** i documenti nell'ordine numerico:

1. Questo documento: stato e prossimo passo.
2. [01_CONTEXT.md](01_CONTEXT.md): requisiti, decisioni e scope.
3. [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md): evidenze del codice, alternative e limiti.
4. [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md): attività, file e verifiche.

Leggere anche le istruzioni applicabili del repository. Verificare branch, commit e working tree prima di usare le analisi come riferimento.

## Stato e checklist

Stato attuale: step 2–6 implementati; revisione statica globale positiva e correzioni circoscritte approvate applicate. Esiti precedenti dell'utente dopo `eb7c31cdd69`: 37 test PHP, 164 asserzioni e 4 test frontend, con rotte/servizi verificati. Dopo le correzioni correnti, test processore e frontend aggiornati da rieseguire; nessun nuovo esito dichiarato. Dettagli e storico nel piano. Validazione funzionale e prestazionale non completata.

Verifica iniziale del consolidamento: branch `improvement/batch-thumbnail-regeneration`, HEAD `2cb42e4b1b5`, working tree pulito. Base sorgente `develop` e analisi storica indicate negli altri documenti.

Gli step corrispondono alla sequenza di `03_IMPLEMENTATION_PLAN.md`:

Ogni step implementativo (2–6) comprende solo i test realmente necessari, preferibilmente aggiornando quelli esistenti, e la revisione statica di codice e test. Codex fornisce comandi esatti e indicazioni manuali, senza eseguire autonomamente test o verifiche funzionali: l'esecuzione spetta all'utente. Distinguere test creati/aggiornati, da eseguire ed eseguiti con esito verificato. Nessuna copertura fine a sé stessa, suite elaborata o duplicazione.

- [x] **Step 1 — Confermare la base e chiudere il progetto minimo:** analisi, documentazione, principi, dipendenze e approvazione delle soluzioni completati.
- [x] **Step 2 — Estrarre le primitive e correggere i difetti direttamente coinvolti:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 3 — Implementare stato temporaneo e mutua esclusione:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 4 — Implementare selezione, cursori e fasi:** implementazione e revisione statica completate; test processore aggiornato dopo la revisione globale da rieseguire; verifiche manuali pendenti.
- [x] **Step 5 — Esporre il protocollo HTTP:** implementazione, revisione statica, test controller e registrazione rotte/servizi verificati; prove funzionali pendenti.
- [x] **Step 6 — Implementare modale e client sequenziale:** implementazione e revisione statica completate; test frontend aggiornati da rieseguire; build e verifiche BO pendenti.
- [ ] **Step 7 — Verificare e chiudere:** completare i test necessari, revisione complessiva, istruzioni per verifiche di integrazione/regressione e funzionali/manuali a carico dell'utente, sintesi degli esiti disponibili.
- [ ] **Step 8 — Rimuovere `_contesto/`: ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.**

Consegna corrente: fase corrente mostrata all'avvio effettivo del batch e lingua predefinita riutilizzata nel batch placeholder; test esistenti adeguati. Regex lasciate invariate per evitare complessità senza beneficio misurato. Demo sincrono fuori scope. Nessuna esecuzione di Codex, nessun push. Nessuna ulteriore attività dello step 7 avviata.

Strategia: test minimi, revisione statica di Codex ed esecuzione manuale dell'utente. Comandi e procedura BO nelle consegne degli step 5–6 in `03_IMPLEMENTATION_PLAN.md`.

## Criticità aperte

- Non restano approvazioni progettuali pendenti sulle soluzioni documentate; conservare i limiti e i rischi descritti nell'analisi.
- Restano da misurare durante lo sviluppo costi delle liste e durata delle singole operazioni; nessuna garanzia prestazionale è stata verificata.

Dettagli e limiti sono negli altri documenti: non duplicarli qui.

## Prossimo passo

**Revisione dell'utente e riesecuzione dei due file di test aggiornati**, poi compilazione asset, pulizia cache e prove BO, sincrone/CLI e prestazionali. Ulteriore validazione dello step 7 solo con nuova autorizzazione; step 8 non avviato.

## Manutenzione

Aggiornare questa checklist al completamento di ogni attività, indicando ciò che è in corso e separando implementazione pronta da validazione ancora da eseguire. Aggiornare gli altri documenti quando cambiano evidenze, decisioni, criticità o piano. Non dichiarare superati test o completate verifiche non eseguite. Non escludere `_contesto/` tramite Git.

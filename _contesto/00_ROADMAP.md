// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### ROADMAP - DA ELIMINARE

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

Stato attuale: step 2–4 implementati, revisionati e consolidati; validazione automatica mirata completata dall’utente. Commit: step 2 `bbeb6cb56dd`, step 3 `4a979b9baed`, step 4 `2cb42e4b1b5`; consolidamento `3bf89c19efd`. L'11 dicembre 2026 l'utente ha eseguito tutti i sei file di test mirati degli step 2–4 sul codice consolidato (`3bf89c19efd`): 23 test, 109 asserzioni, nessun errore o fallimento. Registrazione del processore nel container Symfony confermata. Deprecazioni presenti, origine non ancora accertata. Esiti e comandi in `03_IMPLEMENTATION_PLAN.md`, sezione «Validazione automatica degli step 2–4». Verifiche manuali e prestazionali ancora pendenti.

Verifica iniziale del consolidamento: branch `improvement/batch-thumbnail-regeneration`, HEAD `2cb42e4b1b5`, working tree pulito. Base sorgente `develop` e analisi storica indicate negli altri documenti.

Gli step corrispondono alla sequenza di `03_IMPLEMENTATION_PLAN.md`:

Ogni step implementativo (2–6) comprende solo i test realmente necessari, preferibilmente aggiornando quelli esistenti, e la revisione statica di codice e test. Codex fornisce comandi esatti e indicazioni manuali, senza eseguire autonomamente test o verifiche funzionali: l'esecuzione spetta all'utente. Distinguere test creati/aggiornati, da eseguire ed eseguiti con esito verificato. Nessuna copertura fine a sé stessa, suite elaborata o duplicazione.

- [x] **Step 1 — Confermare la base e chiudere il progetto minimo:** analisi, documentazione, principi, dipendenze e approvazione delle soluzioni completati.
- [x] **Step 2 — Estrarre le primitive e correggere i difetti direttamente coinvolti:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 3 — Implementare stato temporaneo e mutua esclusione:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 4 — Implementare selezione, cursori e fasi:** implementazione, revisione statica e test automatici mirati completati; verifiche manuali pertinenti pendenti.
- [x] **Step 5 — Esporre il protocollo HTTP:** endpoint AJAX e CQRS implementati, revisione statica completata; nuovi test da eseguire.
- [x] **Step 6 — Implementare modale e client sequenziale:** implementazione e revisione statica completate; quattro test frontend, build e verifiche BO da eseguire.
- [ ] **Step 7 — Verificare e chiudere:** completare i test necessari, revisione complessiva, istruzioni per verifiche di integrazione/regressione e funzionali/manuali a carico dell'utente, sintesi degli esiti disponibili.
- [ ] **Step 8 — Rimuovere `_contesto/`: ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.**

Consegna corrente: step 5 e 6 implementati nella stessa sessione, con commit distinti: `b20ed3556d1` e `db0272126c7`. Revisione circoscritta dei sei punti approvata; rimossa classe residua, migliorati errori per fase e corretto test CSRF batch. Test controller adeguati e revisionati staticamente, da eseguire. Test frontend, build e verifiche BO ancora pendenti; nessun push. Gli esiti positivi precedenti non validano automaticamente le nuove modifiche. Step 7 non avviato.

Strategia: test minimi, revisione statica di Codex ed esecuzione manuale dell'utente. Comandi e procedura BO nelle consegne degli step 5–6 in `03_IMPLEMENTATION_PLAN.md`.

## Criticità aperte

- Non restano approvazioni progettuali pendenti sulle soluzioni documentate; conservare i limiti e i rischi descritti nell'analisi.
- Restano da misurare durante lo sviluppo costi delle liste e durata delle singole operazioni; nessuna garanzia prestazionale è stata verificata.

Dettagli e limiti sono negli altri documenti: non duplicarli qui.

## Prossimo passo

**Revisione dell'utente, esecuzione dei test nuovi/aggiornati, build e prova nel BO.** In seguito step 7 solo con nuova autorizzazione. Step 7 e 8 non avviati.

## Manutenzione

Aggiornare questa checklist al completamento di ogni attività, indicando ciò che è in corso e separando implementazione pronta da validazione ancora da eseguire. Aggiornare gli altri documenti quando cambiano evidenze, decisioni, criticità o piano. Non dichiarare superati test o completate verifiche non eseguite. Non escludere `_contesto/` tramite Git.

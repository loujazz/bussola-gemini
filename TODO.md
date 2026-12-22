# Bussola & Cartografia — cose da fare

Lavoro su un branch; il sito si aggiorna da GitHub con `deploy/aggiorna.php` (link a mano con la chiave):
branch di lavoro → `/cai/bussola-prova/`, `main` → `/cai/bussola/`. Il webhook non funziona dietro il proxy di Aruba.
Non pubblicare su `main` finché Netlify è collegato al repository (consuma crediti).

## 1. Da sistemare

- [ ] **Declinazione coerente con le carte.** La scheda parla ancora di "Appennino bolognese e
      pistoiese, circa 3° Est". Calcolarla in automatico per la carta scelta (Baldo, Cusna, zone create)
      con il modello magnetico mondiale (WMM) e mostrare il valore della zona.

## 2. Tecnici

- [ ] **Niente servizi esterni all'avvio.** Sostituire Tailwind preso da internet (pensato per le prove)
      con un file di stile già pronto nello zip; caricare i font dal sito stesso.
- [ ] **App installabile e funzionante senza rete** (Home del telefono, offline con carte e zone salvate).
      Dopo il punto sopra.
- [ ] **Sito vero aggiornato da GitHub.** Staccare Netlify (app.netlify.com → sito → Site configuration →
      Build & deploy → Continuous deployment → Manage repository → Unlink), poi portare il branch di
      lavoro su `main` e aprire il link "Sito vero" di `aggiorna.php`.

## 3. Nuovi contenuti didattici

- [ ] **"Dove sono?" (triangolazione):** sul terreno si prende l'azimut di due riferimenti veri,
      si riportano sulla carta, dove le linee si incrociano lì sei tu.
- [ ] **Quiz sull'anatomia:** "Dov'è la freccia d'orientamento?", tocchi il punto giusto, punteggio finale.
- [ ] **Guida al primo avvio:** tre o quattro fumetti su dove toccare (ghiera, corpo, spostamento, carta).

## Fatto

- [x] Aggiornamento dal sito: `aggiorna.php` scarica l'app da GitHub con un link (provato sulla cartella di prova).
- [x] Pulsante "Rimetti a posto" (corpo e ghiera a 0°, bussola al centro, dimensione predefinita):
      icona nella colonna su computer e pulsante nel riquadro "Angoli della bussola".
- [x] Icone sul tavolo sempre dentro lo schermo anche sui telefoni stretti (320–380 px).
- [x] Pulizia: tolta la vecchia carta disegnata (Doganaccia, Croce Arcana) e le funzioni mai usate
      (compresa quella del vecchio pulsante Reset, sparito da tempo dall'interfaccia).
- [x] Tolti dal repository i due file dei sentieri da 7 MB (restano nella storia di git;
      servono solo a `tools/build_trails.py` per rigenerare i file compatti).
- [x] Sensore del telefono in "Sul Terreno": provato sul sito vero, funziona.
- [x] Tasto Home (logo e titolo, casetta in modalità ingrandita) senza ricaricare la pagina.
- [x] Pulsante per tornare alla scala predefinita della bussola.
- [x] Specchio chiuso all'avvio.
- [x] Anatomia sul banco, con un foglio di carta sbiadito.
- [x] "Sul Terreno" con i luoghi veri visti da A (OpenStreetMap tramite `sentieri.php`), B come meta.
- [x] Tasto "Torna" in "Sul Terreno"; tolti i riferimenti a Silva.
- [x] "Crea zona" da OpenTopoMap, con sentieri tramite `sentieri.php` sul sito.
- [x] Sentieri CAI/SAT sulle carte, bussola in scala reale, reticolo da 1 km, carte OpenTopoMap.
- [x] Pubblicazione su dominio proprio con zip, al posto di Netlify.

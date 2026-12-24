# Bussola & Cartografia — cose da fare

Lavoro su un branch; il sito si aggiorna da GitHub con il pannello `deploy/aggiorna.php?chiave=…`:
branch di lavoro → `/cai/bussola-prova/`, `main` → `/cai/bussola/`. Il webhook non funziona dietro il proxy di Aruba.
Netlify è scollegato dal repository.

**Dopo ogni modifica di `index.html` lanciare `tools/build.sh`**: rigenera `vendor/app.css` (grafica, con
Tailwind) e `sw.js` (copia per l'uso senza rete, con la nuova versione che fa comparire "Ricarica").

## 1. Da sistemare


## 2. Tecnici

(nessuno aperto)

## 3. Nuovi contenuti didattici

- [ ] **In attesa — "Dove sono?" (triangolazione).** L'app mette in un punto nascosto della carta; sul terreno
      si prende l'azimut di due riferimenti veri (cima, rifugio), sulla carta si tracciano le linee all'indietro
      (azimut + 180°) e dove si incrociano lì sei tu; l'app dice di quanti metri si è sbagliato.
      Due versioni possibili: completa (terreno + carta) o semplice (solo carta, i due azimut li dà l'app).
      Solo su carte con i luoghi veri (Baldo, Cusna, zone create). Da decidere quale fare.

## Fatto

- [x] **Freccia di direzione:** disegnata sulla base (componente 18 in Anatomia e nel quiz); sulla carta lampeggia se la bussola è girata di 180°; sul terreno una linea la collega all'orizzonte e un'etichetta dice dove punta (nascosta nel livello Esperto).
- [x] **Interfaccia "tavolo unico":** niente più schede; carta e bussola a tutto schermo, interruttore Carta/Terreno, menu della carta, pastiglia della declinazione, barra in basso (A, B, Parti, Quiz) e scheda laterale che compare solo quando serve.
- [x] Niente servizi esterni all'avvio: grafica in `vendor/app.css` (Tailwind generato), caratteri in `vendor/fonts/` (licenza OFL).
- [x] App installabile e utilizzabile senza rete: `vendor/manifest.webmanifest`, icone in `vendor/icone/`, `sw.js` salva
      pagina, grafica, caratteri, carte e sentieri (circa 2,3 MB). Avviso "Nuova versione disponibile · Ricarica".
      Senza rete non si possono creare zone nuove né cercare per nome (messaggio chiaro).
- [x] Guida al primo avvio: 5 fumetti in Anatomia (sposta, ghiera, corpo con prova pratica riconosciuta), mini-guide alla prima apertura di Carta e Terreno, pulsante "?" per rivederla. Non parte con il link di una zona; "Salta la guida" spegne anche le mini-guide.
- [x] Declinazione facoltativa (interruttore spento all'inizio): valore calcolato con il modello magnetico mondiale WMM2025 per la carta o la zona scelta (Monte Baldo 4,1° E, Monte Cusna 3,9° E a fine 2026), valore a mano, "Usa la mia posizione". Accesa: riga nell'esercizio, "Porta sul terreno" imposta l'azimut magnetico e sul terreno l'ago punta al Nord magnetico. Modello valido fino al 2029: poi va aggiornato il file dei coefficienti.
- [x] Esercizio sulla carta in tre passi: il passo 3 "Leggi l'azimut" spiega dove leggere; a passi 1 e 2 fatti compaiono un segno arancione sotto la linea di indice e una lente che mostra la ghiera ingrandita. Ghiera con tacche ogni 2° e numeri ogni 20°.
- [x] Quiz sull'anatomia (Anatomia → Quiz): 10 domande "Dov'è?", "Cos'è questo?", "A cosa serve?", livelli Base ed Esperto, record nel browser, "Rivedi" sugli errori.
- [x] Pannello di aggiornamento: pulsanti Aggiorna/Apri per prova e sito vero, novità da caricare, registro.
- [x] Netlify scollegato; `main` allineato al branch di lavoro e al sito.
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

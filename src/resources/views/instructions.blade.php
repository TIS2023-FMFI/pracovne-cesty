@php
    use App\Models\User;
    use App\Enums\UserStatus;
    use App\Enums\TripState;

    // The guide is also open to a guest, who has no role (14. 12.)
    $processesTrips = Auth::user()?->can(App\Enums\Permission::PROCESS_TRIPS) ?? false;
@endphp
<x-layout>
    <x-content-box title="Životný cyklus pracovnej cesty">
        <ol>
            <li>Najskôr cestujúci (zamestnanec, doktorand, externista, študent) vyplní údaje o plánovanej ceste a ich potvrdením odošle žiadosť na ďalšie spracovanie sekretariátu (dostane e-mail). Vo formulári je povinná <strong>Inštitúcia</strong> (kam sa cestuje) a treba vyplniť odkaz na udalosť alebo nahrať dokument (napr. pozvánku), stačí jedno z toho. Nepovinne môže vybrať <strong>spolucestujúcich</strong> spomedzi používateľov systému (viacerých vyberie so stlačeným Ctrl). Ak sa za cestu nič nepreplatí, zaškrtne <strong>Cesta bez náhrady</strong>; vtedy netreba ŠPP prvok ani číslo účtu a správa z cesty nemá náklady ani stravné.</li>
            <p></p>
            <strong>STAV CESTY: NOVÁ</strong><x-state-icon :state=TripState::NEW/>
            <p></p>
            <li>Následne sekretariát zadá cestu do systému SOFIA/SAP, kde cesta dostane fakultný identifikátor (ten pridá k ceste aj do systému Cesty), skontroluje a prípadne upraví údaje a potvrdí ich platnosť. Cestujúcemu tým príde e-mail s výzvou podpísať cestovný príkaz. Cesta v systéme je pripravená na to, aby bola zadaná správa o pracovnej ceste po jej skončení. Potvrdenie cesty zároveň vytvorí záznam o neprítomnosti v daných dňoch s neschválenou pracovnou cestou v systéme Prítomnosť na pracovisku a vedeniu katedry pošle e-mail so žiadosťou o schválenie.</li>
            <p></p>
            <strong>STAV CESTY: POTVRDENÁ</strong><x-state-icon :state=TripState::CONFIRMED/>
            <p></p>
            <li>Vedenie katedry v systéme Prítomnosť na pracovisku schváli neprítomnosť cestujúceho v dňoch/hodinách cesty. V prípade, že cestu neschváli, v systéme Cesty ju bude treba stornovať ručne (tým sa aj zmaže zo systému Prítomnosť).</li>
            <p></p>
            <strong>STAV CESTY: POTVRDENÁ</strong><x-state-icon :state=TripState::CONFIRMED/>
            <p></p>
            <li>Cestujúci po skončení cesty zadá údaje o ceste (deň po návrate príde upozornenie) do systému Cesty - výdavky, dopravný prostriedok, môže upraviť aj dátumy a časy. Ak cestujúci nezadá správu do určitého termínu, je upozornený ešte raz, aby údaje zadal. Sekretariát dostane e-mail, že údaje boli zadané. K nákladom môže cestujúci nahrať <strong>doklady</strong> (bločky, faktúry, aj viac súborov naraz). Doklad sa uloží hneď po výbere súboru a kým cestujúci nepodá správu, nesprávny doklad môže odstrániť. Ak požiadal o úhradu konferenčného poplatku vopred, môže k ceste nahrať aj faktúru k vložnému alebo výzvu na platbu, a to kedykoľvek, kým cesta nie je spracovaná.</li>
            <p></p>
            <strong>STAV CESTY: UKONČENÁ</strong><x-state-icon :state=TripState::COMPLETED/>
            <p></p>
            <li>Následne sekretariát vytlačí správu, vyúčtuje cestu v systéme SAP a potvrdí vyúčtovanie. Cestujúcemu príde e-mail s výzvou podpísať na sekretariáte celé vyúčtovanie cesty.</li>
            <p></p>
            <strong>STAV CESTY: SPRACOVANÁ</strong><x-state-icon :state=TripState::CLOSED/>
            <p></p>
            <li>Vo výnimočných prípadoch vie sekretariát ešte zmeniť údaje o skončenej ceste.</li>
        </ol>
          <p></p>
          <p>V stavoch <strong>NOVÁ</strong><x-state-icon :state=TripState::NEW/> alebo <strong>POTVRDENÁ</strong><x-state-icon :state=TripState::CONFIRMED/> môže cestujúci požiadať o stornovanie cesty (cesta prejde do stavu <strong>ŽIADOSŤ O STORNO</strong><x-state-icon :state=TripState::CANCELLATION_REQUEST/>). Sekretariát vie cestu stornovať v stave <strong>NOVÁ</strong><x-state-icon :state=TripState::NEW/> alebo na žiadosť cestujúceho, ktorú urobil v stave <strong>NOVÁ</strong><x-state-icon :state=TripState::NEW/> alebo <strong>POTVRDENÁ</strong><x-state-icon :state=TripState::CONFIRMED/>. Stornovaná cesta sa zmaže z Prítomnosti na pracovisku a v systéme Pracovné cesty zostane evidovaná v stave <strong>STORNOVANÁ</strong><x-state-icon :state=TripState::CANCELLED/>.</p>
          <p></p>
          <x-content-section title="Nápoveda">
          <p>Pri vypĺňaní formulára na tvorbu a editáciu pracovnej cesty môžu používatelia natrafiť na červené otázniky. Po kliknutí na otáznik sa zobrazí nápoveda, ktorá používateľovi podrobnejšie vysvetlí, ako má dané políčko vyplniť.</p>
          <x-tooltip text="Otvorili ste ukážkovú nápovedu. Opätovným kliknutím na otáznik nápovedu zavriete." icon="question-circle"></x-tooltip>
          </x-content-section>
    </x-content-box>

    @if($processesTrips)
    <x-content-box title="Návod pre sekretariát">
        <x-content-section title="Práca s ŠPP prvkami">
            <il>
                <li>Po kliknutí na tlačidlo "<strong>ŠPP prvky</strong>" sa Vám zobrazí stránka na prácu s ŠPP prvkami.</li>
                <li>Prvý formulár slúži na deaktiváciu existujúcich prvkov. Vyberiete prvok, ktorý chcete deaktivovať a stlačíte tlačidlo "<strong>Deaktivovať</strong>".</li>
                <li>Druhý formulár slúži na aktiváciu neaktívnych prvkov. Vyberiete prvok, ktorý chcete aktivovať a stlačíte tlačidlo "<strong>Aktivovať</strong>".</li>
                <li>Posledný formulár je na vytváranie nových prvkov a editáciu existujúcich. V ponuke "<strong>Výber ŠPP prvku</strong>" si zvolíte prvok, ktorý chcete editovať. Do formulára sa načítajú údaje tohto prvku a môžete ich upravovať. Po úpravách stlačíte tlačidlo "<strong>Uložiť zmeny</strong>".</li>
                <li>V prípade, že ste v ponuke "<strong>Výber ŠPP prvku</strong>" zvolili možnosť "<strong>Nový prvok</strong>", formulár ostane prázdny. Vyplňte ho a stlačte "<strong>Pridať ŠPP prvok</strong>" na uloženie nového prvku.</li>
            </il>
        </x-content-section>
        <x-content-section title="Deaktivovanie účtov">
            <il>
                <li>V časti "<strong>Prehľad</strong>" vidíte zoznam používateľov. V zátvorke vidíte, či máte zobrazených aktívnych alebo neaktívnych používateľov.</li>
                <li>Medzi aktívnymi a neaktívnymi používateľmi sa prepínate klikaním na tlačidlo "<strong>Aktívni používatelia</strong>"/"<strong>Neaktívni používatelia</strong>" (Popis na tlačidle sa mení podľa toho, na ktorý typ používateľov Vás tlačidlo prepne).</li>
                <li>Ak kliknete na meno niektorého <strong>aktívneho</strong> používateľa, pod zoznamom používateľov sa zjaví tlačidlo "<strong>Deaktivovať účet: MENO PRIEZVISKO</strong>".</li>
                <li>Po kliknutí na toto tlačidlo sa Vám zjaví vyskakovacie okno, kde potvrdíte, že zvolený účet skutočne chcete deaktivovať.</li>
                <li>Ak kliknete na meno niektorého <strong>neaktívneho</strong> používateľa, pod zoznamom používateľov sa zjaví tlačidlo "<strong>Aktivovať účet: MENO PRIEZVISKO</strong>".</li>
                <li>Po kliknutí na toto tlačidlo sa Vám zjaví vyskakovacie okno, kde potvrdíte, že zvolený účet skutočne chcete aktivovať.</li>
            </il>
        </x-content-section>
    </x-content-box>
    @endif
</x-layout>

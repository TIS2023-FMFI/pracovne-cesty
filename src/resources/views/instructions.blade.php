@php
    use App\Models\User;
    use App\Enums\UserStatus;
    use App\Enums\TripState;

    // The guide is also open to a guest, who has no role (14. 12.)
    $processesTrips = Auth::user()?->can(App\Enums\Permission::PROCESS_TRIPS) ?? false;
@endphp
<x-layout>
    <x-content-box :title="__('Životný cyklus pracovnej cesty')">
        <ol>
            <li>{!! __('Najskôr cestujúci (zamestnanec, doktorand, externista, študent) vyplní údaje o plánovanej ceste a ich potvrdením odošle žiadosť na ďalšie spracovanie sekretariátu (dostane e-mail). Vo formulári je povinná <strong>Inštitúcia</strong> (kam sa cestuje) a treba vyplniť odkaz na udalosť alebo nahrať dokument (napr. pozvánku), stačí jedno z toho. Nepovinne môže vybrať <strong>spolucestujúcich</strong> spomedzi používateľov systému (viacerých vyberie so stlačeným Ctrl). Ak sa za cestu nič nepreplatí, zaškrtne <strong>Cesta bez náhrady</strong>; vtedy netreba ŠPP prvok ani číslo účtu a správa z cesty nemá náklady ani stravné.') !!}</li>
            <p></p>
            <strong>{{ __('Stav cesty') }}: {{ TripState::NEW->label() }}</strong><x-state-icon :state=TripState::NEW/>
            <p></p>
            <li>{{ __('Následne sekretariát zadá cestu do systému SOFIA/SAP, kde cesta dostane fakultný identifikátor (ten pridá k ceste aj do systému Cesty), skontroluje a prípadne upraví údaje a potvrdí ich platnosť. Cestujúcemu tým príde e-mail s výzvou podpísať cestovný príkaz. Cesta v systéme je pripravená na to, aby bola zadaná správa o pracovnej ceste po jej skončení. Potvrdenie cesty zároveň vytvorí záznam o neprítomnosti v daných dňoch s neschválenou pracovnou cestou v systéme Prítomnosť na pracovisku a vedeniu katedry pošle e-mail so žiadosťou o schválenie.') }}</li>
            <p></p>
            <strong>{{ __('Stav cesty') }}: {{ TripState::CONFIRMED->label() }}</strong><x-state-icon :state=TripState::CONFIRMED/>
            <p></p>
            <li>{{ __('Vedenie katedry na stránke „Neprítomnosti na schválenie“ (alebo v systéme Prítomnosť na pracovisku) schváli neprítomnosť cestujúceho v dňoch/hodinách cesty. V prípade, že cestu neschváli, v systéme Cesty ju bude treba stornovať ručne (tým sa aj zmaže zo systému Prítomnosť).') }}</li>
            <p></p>
            <strong>{{ __('Stav cesty') }}: {{ TripState::CONFIRMED->label() }}</strong><x-state-icon :state=TripState::CONFIRMED/>
            <p></p>
            <li>{!! __('Cestujúci po skončení cesty zadá údaje o ceste (deň po návrate príde upozornenie) do systému Cesty - výdavky, dopravný prostriedok, môže upraviť aj dátumy a časy. Ak cestujúci nezadá správu do určitého termínu, je upozornený ešte raz, aby údaje zadal. Sekretariát dostane e-mail, že údaje boli zadané. K nákladom môže cestujúci nahrať <strong>doklady</strong> (bločky, faktúry, aj viac súborov naraz). Doklad sa uloží hneď po výbere súboru a kým cestujúci nepodá správu, nesprávny doklad môže odstrániť. Ak požiadal o úhradu konferenčného poplatku vopred, môže k ceste nahrať aj faktúru k vložnému alebo výzvu na platbu, a to kedykoľvek, kým cesta nie je spracovaná.') !!}</li>
            <p></p>
            <strong>{{ __('Stav cesty') }}: {{ TripState::COMPLETED->label() }}</strong><x-state-icon :state=TripState::COMPLETED/>
            <p></p>
            <li>{{ __('Následne sekretariát vytlačí správu, vyúčtuje cestu v systéme SAP a potvrdí vyúčtovanie. Cestujúcemu príde e-mail s výzvou podpísať na sekretariáte celé vyúčtovanie cesty.') }}</li>
            <p></p>
            <strong>{{ __('Stav cesty') }}: {{ TripState::CLOSED->label() }}</strong><x-state-icon :state=TripState::CLOSED/>
            <p></p>
            <li>{{ __('Vo výnimočných prípadoch vie sekretariát ešte zmeniť údaje o skončenej ceste.') }}</li>
        </ol>
          <p></p>
          <p>{{ __('V stavoch Nová alebo Potvrdená môže cestujúci požiadať o stornovanie cesty (cesta prejde do stavu Žiadosť o stornovanie). Sekretariát vie cestu stornovať v stave Nová alebo na žiadosť cestujúceho, ktorú urobil v stave Nová alebo Potvrdená. Stornovaná cesta sa zmaže z Prítomnosti na pracovisku a v systéme Pracovné cesty zostane evidovaná v stave Stornovaná.') }}</p>
          <p></p>
          <x-content-section :title="__('Prihlásenie')">
          <p>{{ __('Zamestnanci a doktorandi sa prihlasujú menom a heslom zo systému Prítomnosť na pracovisku; tam si menia aj heslo, meno a e-mail. Kto v Prítomnosti nie je, dostane od sekretariátu pozvánku na registráciu. Na vlastnom zariadení môžete zaškrtnúť „Zapamätať na tomto zariadení“, prihlásenie potom platí 30 dní.') }}</p>
          </x-content-section>
          <x-content-section :title="__('Môj profil')">
          <p>{{ __('Osobné údaje, číslo účtu a predvoľby novej cesty (miesta, časy, dopravný prostriedok, ŠPP prvok) si nastavíte v profile; otvoríte ho kliknutím na svoje meno vpravo hore. Formulár cesty údaje z profilu preberá a pýta sa len na to, čo v profile chýba.') }}</p>
          </x-content-section>
          <x-content-section :title="__('Nápoveda')">
          <p>{{ __('Pri vypĺňaní formulára na tvorbu a editáciu pracovnej cesty môžu používatelia natrafiť na červené otázniky. Po kliknutí na otáznik sa zobrazí nápoveda, ktorá používateľovi podrobnejšie vysvetlí, ako má dané políčko vyplniť.') }}</p>
          <x-tooltip :text="__('Otvorili ste ukážkovú nápovedu. Opätovným kliknutím na otáznik nápovedu zavriete.')" icon="question-circle"></x-tooltip>
          </x-content-section>
    </x-content-box>

    @if($processesTrips)
    <x-content-box :title="__('Návod pre sekretariát')">
        <x-content-section :title="__('Práca s ŠPP prvkami')">
            <il>
                <li>{!! __('Po kliknutí na tlačidlo "<strong>ŠPP prvky</strong>" sa Vám zobrazí stránka na prácu s ŠPP prvkami.') !!}</li>
                <li>{!! __('Prvý formulár slúži na deaktiváciu existujúcich prvkov. Vyberiete prvok, ktorý chcete deaktivovať a stlačíte tlačidlo "<strong>Deaktivovať</strong>".') !!}</li>
                <li>{!! __('Druhý formulár slúži na aktiváciu neaktívnych prvkov. Vyberiete prvok, ktorý chcete aktivovať a stlačíte tlačidlo "<strong>Aktivovať</strong>".') !!}</li>
                <li>{!! __('Posledný formulár je na vytváranie nových prvkov a editáciu existujúcich. V ponuke "<strong>Výber ŠPP prvku</strong>" si zvolíte prvok, ktorý chcete editovať. Do formulára sa načítajú údaje tohto prvku a môžete ich upravovať. Po úpravách stlačíte tlačidlo "<strong>Uložiť zmeny</strong>".') !!}</li>
                <li>{!! __('V prípade, že ste v ponuke "<strong>Výber ŠPP prvku</strong>" zvolili možnosť "<strong>Nový prvok</strong>", formulár ostane prázdny. Vyplňte ho a stlačte "<strong>Pridať ŠPP prvok</strong>" na uloženie nového prvku.') !!}</li>
            </il>
        </x-content-section>
        <x-content-section :title="__('Ľudia a ich účty')">
            <il>
                <li>{!! __('V menu "<strong>Nastavenia – Ľudia</strong>" je zoznam účtov. Človeka nájdete podľa mena, prihlasovacieho mena alebo e-mailu; deaktivované účty si zobrazíte voľbou "<strong>Deaktivované účty</strong>".') !!}</li>
                <li>{!! __('Kliknutím na meno otvoríte kartu človeka: osobné údaje, typ cestujúceho a osobné číslo v Prítomnosti. Zmeny uložíte tlačidlom "<strong>Uložiť údaje</strong>".') !!}</li>
                <li>{{ __('Pri účte z Prítomnosti sa meno a e-mail menia v Prítomnosti, tu sú len na čítanie.') }}</li>
                <li>{!! __('Na karte je aj tlačidlo "<strong>Deaktivovať účet</strong>", pri deaktivovanom účte "<strong>Aktivovať účet</strong>".') !!}</li>
                <li>{!! __('Nových ľudí pozvete tlačidlom "<strong>Poslať pozvánky</strong>" nad zoznamom.') !!}</li>
            </il>
        </x-content-section>
    </x-content-box>
    @endif
</x-layout>

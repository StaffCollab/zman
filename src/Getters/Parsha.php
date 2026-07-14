<?php

namespace Zman\Getters;

trait Parsha
{
    /**
     * Get the parsha in this format.
     *
     * @var string
     */
    protected $format;

    /**
     * Get the parshas hashavua in English.
     *
     * @param  bool   $galus
     * @return string
     */
    public function parshasHashavuaEnglish($galus = null)
    {
        $this->format = 'english';

        return $this->parshasHashavua($galus);
    }

    /**
     * Get the parshas hashavua in Hebrew.
     *
     * @param  bool   $galus
     * @return string
     */
    public function parshasHashavuaHebrew($galus = null)
    {
        $this->format = 'hebrew';

        return $this->parshasHashavua($galus);
    }

    /**
     * Look up the parsha by its index.
     *
     * @param  int  $index
     * @return string
     */
    private function parshios($index, $format = null)
    {
        return PARSHIOS[$index][$format ?? $this->format];
    }

    /**
     * Get the current week's Parsha.
     *
     * @return string|null
     */
    private function parshasHashavua($galus = null)
    {
        $galus = $this->getGalusMode($galus);

        // Yuntif does not have a parsha
        if ($this->comingShabbos()->isYuntif() || $this->comingShabbos()->isCholHamoed()) {
            return null;
        }

        // Breishis is the first Shabbos after Simchas Torah
        $simchasTorah = self::dayOfSimchasTorah($this->jewishYear, $galus);
        $shabbosBereishis = self::dayOfSimchasTorah($this->jewishYear, $galus)->addDays(6 - $simchasTorah->dayOfWeek);
        if ($this->between($simchasTorah, $shabbosBereishis)) {
            return $this->parshios(0);
        }

        // Until Adar everything goes in order
        // If it is a regular year the 4 are doubled
        // Carbon 3's diffInWeeks() returns an exact (fractional) float instead of
        // truncating like older Carbon versions did, so we truncate explicitly here.
        // We also anchor on the coming Shabbos (rather than $this directly) so this
        // is correct regardless of which day of the week $this falls on.
        $offset = 0;
        $shabbos = (int) abs($this->comingShabbos()->diffInWeeks($shabbosBereishis->copy()->addDay())) + 1;

        $p = static::firstDayOfPesach($this->jewishYear);
        // Capture Pesach's day of week before $p gets mutated by addDays() below
        // (Carbon objects are mutable, so $p->addDays(7) below shifts $p itself).
        $pesachIsSunday = $p->dayOfWeek === 0;
        if ($this->gt($p)) {
            // if last day of pesach is shabbos we lose a second parsha in galus
            $offset -= $galus && $p->addDays(7)->isShabbos() && !$this->isPesach() ? 2 : 1;
        }

        if (!$this->isJewishLeapYear()) {
            // Vayakhel and Pekudei are normally combined in a non-leap year, except
            // when Rosh Hashana falls on Thursday and Pesach falls on Sunday, in
            // which case they're read separately.
            $vayakheilPekudeiSeparate = $pesachIsSunday && static::firstDayOfRoshHashana($this->jewishYear)->dayOfWeek === 4;

            $doubledPairs = $vayakheilPekudeiSeparate
                ? [26 => 'Tazria', 28 => 'Acharei Mos', 31 => 'Behar']
                : [21 => 'Vayakheil', 26 => 'Tazria', 28 => 'Acharei Mos', 31 => 'Behar'];

            foreach ($doubledPairs as $index => $name) {
                if ($this->parshios($shabbos + $offset, 'english') === $name) {
                    return $this->parshios($shabbos + $offset) . ' - ' . $this->parshios($shabbos + $offset + 1);
                }
                $offset += $shabbos + $offset > $index ? 1 : 0;
            }
        }

        // if second day shavuos is shabbos then we read chukas and balak together
        if ($galus && static::firstDayOfShavuos($this->jewishYear)->dayOfWeek === 5) {
            $offset -= $this->gt(static::firstDayOfShavuos($this->jewishYear)->addDay()) ? 1 : 0;

            // Chukas' index (38) is fixed regardless of leap year; comparing against
            // the raw $shabbos count (as before) assumed a non-leap year's week
            // count, which put it at the wrong week in leap years.
            if ($this->parshios($shabbos + $offset, 'english') === 'Chukas') {
                return $this->parshios($shabbos + $offset) . ' - ' . $this->parshios($shabbos + $offset + 1);
            }
            $offset += $shabbos + $offset > 38 ? 1 : 0;
        }

        // matos masei are together unless a leap year started on thursday
        // or in israel in a leap year where the last day of pesach was shabbos in galus
        $together = !($this->isJewishLeapYear() && static::firstDayOfRoshHashana($this->jewishYear)->isThursday());
        $together = (!$galus && $this->isJewishLeapYear() && $p->isShabbos()) ? false : $together;

        if ($together) {
            if ($this->parshios($shabbos + $offset, 'english') === 'Matos') {
                return $this->parshios($shabbos + $offset) . ' - ' . $this->parshios($shabbos + $offset + 1);
            }
            $offset += $shabbos + $offset > 40 ? 1 : 0;
        }

        // netzavim and vayelech are together unless there are two shabbosim between R"H and sukkos
        $isBetweenRHAndSukkos = $this->between(static::firstDayOfRoshHashana($this->jewishYear), static::dayOfShminiAtzeres($this->jewishYear));

        $j = $isBetweenRHAndSukkos ? 0 : 1;

        $rh = static::firstDayOfRoshHashana($this->jewishYear + $j);
        $su = static::firstDayOfSukkos($this->jewishYear + $j);
        $count = 0;

        $day = $rh->copy()->addDay();
        while ($day->lt($su)) {
            $count += $day->isShabbos() && !$day->isYomKippur() ? 1 : 0;
            $day->addDay();
        }

        // Nitzavim-Vayelech is the last regular (forward-indexed) reading before
        // Rosh Hashana, so there's no subsequent week in this branch that needs an
        // extra offset; a stray "$offset += $shabbos > 46" here (using the raw,
        // non-leap-calibrated week count instead of the index) used to wrongly
        // bump weeks like Ki Savo forward whenever a leap year's raw week count
        // ran past 46 before actually reaching Nitzavim.
        if ($count < 2 && $this->parshios($shabbos + $offset, 'english') === 'Nitzavim') {
            return $this->parshios($shabbos + $offset) . ' - ' . $this->parshios($shabbos + $offset + 1);
        }

        if ($isBetweenRHAndSukkos) {
            $shuva = $rh->copy()->addDays(6 - ($rh->dayOfWeek !== 6 ? $rh->dayOfWeek : -1));
            if ($this->lte($shuva)) {
                return $this->parshios(53 - $count);
            }

            if ($count < 2) {
                return $this->parshios(53);
            }

            return $this->lte($shuva->addWeek()) ? $this->parshios(52) : $this->parshios(53);
        }

        return $this->parshios($shabbos + $offset);
    }
}

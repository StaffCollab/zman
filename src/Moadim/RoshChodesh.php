<?php

namespace Zman\Moadim;

trait RoshChodesh
{
    /**
     * Checks if the date is a Rosh Chodesh.
     * Rosh Chodesh is chal on the 1st and
     * 30th of every single month, except
     * 1 Tishrei, which is Rosh Hashana.
     *
     * @return bool
     */
    public function isRoshChodesh()
    {
        if ($this->jewishMonth === 1 && $this->jewishDay === 1) {
            return false;
        }

        return $this->jewishDay === 30 || $this->jewishDay === 1;
    }
}

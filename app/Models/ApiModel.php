<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

abstract class ApiModel extends Model
{
    protected function serializeDate(DateTimeInterface $date): string
    {
        $format = $date->format('u') === '000000' ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i:s.u';

        return $date->format($format);
    }

    public function getDateFormat()
    {
        return 'Y-m-d H:i:s.u';
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Dzongkhag: string implements HasLabel
{
    case Bumthang = 'bumthang';
    case Chhukha = 'chhukha';
    case Dagana = 'dagana';
    case Gasa = 'gasa';
    case Haa = 'haa';
    case Lhuentse = 'lhuentse';
    case Mongar = 'mongar';
    case Paro = 'paro';
    case Pemagatshel = 'pemagatshel';
    case Punakha = 'punakha';
    case SamdrupJongkhar = 'samdrup_jongkhar';
    case Samtse = 'samtse';
    case Sarpang = 'sarpang';
    case Thimphu = 'thimphu';
    case Trashigang = 'trashigang';
    case Trashiyangtse = 'trashiyangtse';
    case Trongsa = 'trongsa';
    case Tsirang = 'tsirang';
    case WangduePhodrang = 'wangdue_phodrang';
    case Zhemgang = 'zhemgang';

    public function getLabel(): string
    {
        return match ($this) {
            self::SamdrupJongkhar => 'Samdrup Jongkhar',
            self::WangduePhodrang => 'Wangdue Phodrang',
            default => $this->name,
        };
    }
}

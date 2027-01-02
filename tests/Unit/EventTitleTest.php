<?php

namespace Tests\Unit;

use App\Support\EventTitle;
use Tests\TestCase;

class EventTitleTest extends TestCase
{
    public function test_parts_that_only_repeat_the_city_or_the_date_are_left_out(): void
    {
        foreach ([
            'Водопроводчикът | МЕНАР 2027 | Стара Загора' => 'Водопроводчикът, МЕНАР 2027',
            'Не питай как | Стара Загора | 29.01.2027' => 'Не питай как',
            'МЕНАР филм фест 2027 | Стара Загора | 15-30 януари' => 'МЕНАР филм фест 2027',
            '27.01 Стара Загора • Беше ми 100лично • Stand-up' => 'Беше ми 100лично, Stand-up',
            'BLACK VEIL BRIDES | SOFIA | 09.02.2027' => 'BLACK VEIL BRIDES',
            'Кой е още жив? | МЕНАР 2027 | Стара Загора' => 'Кой е още жив? МЕНАР 2027',
            'Пловдив | Стара Загора' => 'Пловдив | Стара Загора',
            'Концерт в София' => 'Концерт в София',
            'Дискотека на 80-те и 90-те | ITALO DISCO' => 'Дискотека на 80-те и 90-те, ITALO DISCO',
        ] as $title => $clean) {
            $this->assertSame($clean, EventTitle::clean($title));
        }
    }
}

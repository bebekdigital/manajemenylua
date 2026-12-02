<?php

namespace Tests\Unit;

use App\Services\StudentIdentityPdfService;
use PHPUnit\Framework\TestCase;

class StudentIdentityFormattingTest extends TestCase
{
    public function test_parent_degrees_remain_all_uppercase_while_names_are_title_cased(): void
    {
        $service = new StudentIdentityPdfService;

        $this->assertSame('Budi Santoso, S.PD.', $service->formatIdentityPersonName('BUDI SANTOSO, S.PD.'));
        $this->assertSame('Budi Santoso, S.PD., M.PD.I.', $service->formatIdentityPersonName('budi santoso, s.pd., m.pd.i.'));
        $this->assertSame('H. Ahmad Dahlan, S.AG.', $service->formatIdentityPersonName('h. ahmad dahlan, s.ag.'));
        $this->assertSame('HJ. Siti Aminah, S.E., M.M.', $service->formatIdentityPersonName('hj. siti aminah, s.e., m.m.'));
        $this->assertSame('DR. DRS. H. Suparman, M.SI.', $service->formatIdentityPersonName('dr. drs. h. suparman, m.si.'));
        $this->assertSame('IR. Hendra Wijaya, ST, MT', $service->formatIdentityPersonName('ir. hendra wijaya, st, mt'));
        $this->assertSame('PROF. DR. KH. Abdurrahman, M.A.', $service->formatIdentityPersonName('prof. dr. kh. abdurrahman, m.a.'));
        $this->assertSame('Dewi Lestari, A.MD.KEB.', $service->formatIdentityPersonName('DEWI LESTARI, A.Md.Keb.'));
        $this->assertSame('Agus Setiawan S.KOM', $service->formatIdentityPersonName('AGUS SETIAWAN s.kom'));
        $this->assertSame('Rina Kusumawati (Almh.)', $service->formatIdentityPersonName('RINA KUSUMAWATI (ALMH.)'));
        $this->assertSame('Muhammad Al-Faruq', $service->formatIdentityPersonName('MUHAMMAD AL-FARUQ'));
    }

    public function test_school_and_address_acronyms_keep_existing_title_case_rules(): void
    {
        $service = new StudentIdentityPdfService;

        $this->assertSame('SDIT Ulil Albab Karanganyar', $service->formatIdentityTitleCase('SDIT ULIL ALBAB KARANGANYAR'));
        $this->assertSame('MIN 1 Karanganyar', $service->formatIdentityTitleCase('min 1 karanganyar'));
        $this->assertSame('MIM Nurul Islam', $service->formatIdentityTitleCase('mim nurul islam'));
        $this->assertSame('SDN 01 Selokaton RT 02/RW 05', $service->formatIdentityTitleCase('sdn 01 selokaton rt 02/rw 05'));
    }
}

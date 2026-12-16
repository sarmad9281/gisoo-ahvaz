<?php

declare(strict_types=1);

/** Borkowski's break-year algorithm; arithmetic truncates towards zero. */
final class Jalali
{
    private const BREAKS = [-61,9,38,199,426,686,756,818,1111,1181,1210,1635,2060,2097,2192,2262,2324,2394,2456,3178];
    public const MONTHS = [1=>'فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
    public const WEEKDAYS = ['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
    private static function mod(int $a,int $b): int { return $a-intdiv($a,$b)*$b; }
    private static function jalCal(int $jy): array
    {
        $gy=$jy+621; $leapJ=-14; $jp=self::BREAKS[0];
        if ($jy<$jp || $jy>=3178) throw new InvalidArgumentException('Invalid Jalali year');
        foreach (array_slice(self::BREAKS,1) as $jm) {
            $jump=$jm-$jp; if ($jy<$jm) break;
            $leapJ+=intdiv($jump,33)*8+intdiv(self::mod($jump,33),4); $jp=$jm;
        }
        $n=$jy-$jp; $leapJ+=intdiv($n,33)*8+intdiv(self::mod($n,33)+3,4);
        if (self::mod($jump,33)===4 && $jump-$n===4) $leapJ++;
        $leapG=intdiv($gy,4)-intdiv((intdiv($gy,100)+1)*3,4)-150;
        $march=20+$leapJ-$leapG;
        if ($jump-$n<6) $n=$n-$jump+intdiv($jump+4,33)*33;
        $leap=self::mod(self::mod($n+1,33)-1,4); if ($leap===-1) $leap=4;
        return ['gy'=>$gy,'march'=>$march,'leap'=>$leap];
    }
    private static function g2d(int $gy,int $gm,int $gd): int
    {
        $d=intdiv(($gy+intdiv($gm-8,6)+100100)*1461,4)+intdiv(153*self::mod($gm+9,12)+2,5)+$gd-34840408;
        return $d-intdiv(intdiv($gy+100100+intdiv($gm-8,6),100)*3,4)+752;
    }
    private static function d2g(int $jdn): array
    {
        $j=4*$jdn+139361631; $j+=intdiv(intdiv(4*$jdn+183187720,146097)*3,4)*4-3908;
        $i=intdiv(self::mod($j,1461),4)*5+308; $gd=intdiv(self::mod($i,153),5)+1;
        $gm=self::mod(intdiv($i,153),12)+1; $gy=intdiv($j,1461)-100100+intdiv(8-$gm,6);
        return [$gy,$gm,$gd];
    }
    public static function toGregorian(int $jy,int $jm,int $jd): array
    {
        $r=self::jalCal($jy); return self::d2g(self::g2d($r['gy'],3,$r['march'])+($jm-1)*31-intdiv($jm,7)*($jm-7)+$jd-1);
    }
    public static function toJalali(int $gy,int $gm,int $gd): array
    {
        $jdn=self::g2d($gy,$gm,$gd); $jy=$gy-621; $r=self::jalCal($jy); $k=$jdn-self::g2d($gy,3,$r['march']);
        if ($k>=0) { if ($k<=185) return [$jy,1+intdiv($k,31),self::mod($k,31)+1]; $k-=186; }
        else { $jy--; $k+=179; if ($r['leap']===1) $k++; }
        return [$jy,7+intdiv($k,30),self::mod($k,30)+1];
    }
    public static function isLeap(int $jy): bool { return self::jalCal($jy)['leap']===0; }
    public static function monthLength(int $jy,int $jm): int { if ($jm<1 || $jm>12) throw new InvalidArgumentException('Invalid month'); return $jm<=6?31:($jm<=11?30:(self::isLeap($jy)?30:29)); }
    public static function isValid(int $jy,int $jm,int $jd): bool { return $jy>=1200 && $jy<=1600 && $jm>=1 && $jm<=12 && $jd>=1 && $jd<=self::monthLength($jy,$jm); }
    public static function toEnglishDigits(string $s): string { return strtr($s,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']); }
    public static function toPersianDigits(string|int $s): string { return strtr((string)$s,['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']); }
    public static function tehranNow(): DateTimeImmutable { return new DateTimeImmutable('now',new DateTimeZone('+03:30')); }
    public static function todayYmd(): string { $n=self::tehranNow(); [$y,$m,$d]=self::toJalali((int)$n->format('Y'),(int)$n->format('m'),(int)$n->format('d')); return sprintf('%04d%02d%02d',$y,$m,$d); }
    public static function currentYear(): int { return (int)substr(self::todayYmd(),0,4); }
    public static function nowInputValue(): string { return self::inputFromDate(self::tehranNow()); }
    private static function inputFromDate(DateTimeImmutable $date): string { [$y,$m,$d]=self::toJalali((int)$date->format('Y'),(int)$date->format('m'),(int)$date->format('d')); return sprintf('%04d/%02d/%02d %s',$y,$m,$d,$date->format('H:i')); }
    private static function readDate(?string $raw): ?DateTimeImmutable
    {
        if ($raw===null || trim($raw)==='') return null;
        // Reject invalid or partially parsed dates rather than normalizing them silently.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})?)?$/D',$raw)) return null;
        try { $d=new DateTimeImmutable($raw,new DateTimeZone('+03:30')); $errors=DateTimeImmutable::getLastErrors(); if ($errors!==false && ($errors['warning_count'] || $errors['error_count'])) return null; return $d->setTimezone(new DateTimeZone('+03:30')); } catch (Throwable) { return null; }
    }
    public static function toInputValue(?string $gregorian): string { $d=self::readDate($gregorian); if (!$d) return ''; try { return self::inputFromDate($d); } catch (Throwable) { return ''; } }
    public static function formatDate(?string $gregorian,bool $withMonthName=false): string
    {
        $d=self::readDate($gregorian); if (!$d) return '';
        try { [$y,$m,$day]=self::toJalali((int)$d->format('Y'),(int)$d->format('m'),(int)$d->format('d')); } catch (Throwable) { return ''; }
        return self::toPersianDigits($withMonthName ? $day.' '.self::MONTHS[$m].' '.$y : sprintf('%04d/%02d/%02d',$y,$m,$day));
    }
    public static function formatDateTime(?string $gregorian,bool $withWeekday=false,bool $withMonthName=true): string
    {
        $d=self::readDate($gregorian); if (!$d) return ''; $date=self::formatDate($d->format('Y-m-d H:i:s'),$withMonthName); if ($date==='') return '';
        return ($withWeekday ? self::WEEKDAYS[(int)$d->format('w')].' ' : '').$date.' · '.self::toPersianDigits($d->format('H:i'));
    }
    public static function parseDateTime(mixed $raw): ?string
    {
        $message='تاریخ و ساعت واردشده معتبر نیست.';
        if ($raw===null || $raw==='') return null;
        if (!is_string($raw) || str_contains($raw,"\0")) throw new DomainException($message);
        $raw=trim(self::toEnglishDigits($raw)); if ($raw==='') return null;
        if (preg_match('/^(1[3-5]\d\d)([\/-])(\d{2})\2(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/D',$raw,$m)) {
            $y=(int)$m[1]; $month=(int)$m[3]; $day=(int)$m[4]; $h=(int)$m[5]; $min=(int)$m[6]; $sec=(int)($m[7]??0);
            if (!self::isValid($y,$month,$day) || $h>23 || $min>59 || $sec>59) throw new DomainException($message);
            [$gy,$gm,$gd]=self::toGregorian($y,$month,$day); return sprintf('%04d-%02d-%02d %02d:%02d:%02d',$gy,$gm,$gd,$h,$min,$sec);
        }
        if (preg_match('/^(19\d\d|20\d\d|21\d\d|2200)-/D',$raw)) foreach (['!Y-m-d\\TH:i','!Y-m-d\\TH:i:s','!Y-m-d H:i','!Y-m-d H:i:s'] as $format) {
            $date=DateTimeImmutable::createFromFormat($format,$raw); $errors=DateTimeImmutable::getLastErrors();
            if ($date!==false && ($errors===false || (!$errors['warning_count'] && !$errors['error_count'])) && $date->format(substr($format,1))===$raw) return $date->format('Y-m-d H:i:s');
        }
        throw new DomainException($message);
    }
}

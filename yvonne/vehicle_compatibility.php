<?php
/**
 * Vehicle Compatibility System
 * 
 * Provides comprehensive vehicle-to-parts matching functionality
 * including VIN decoding, year/make/model selection, and fitment data
 */

require_once 'db.php';

class VehicleCompatibility {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Get all vehicle makes
     */
    public function getMakes() {
        $sql = "SELECT * FROM vehicle_makes WHERE is_active = TRUE ORDER BY make_name ASC";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get models for a specific make
     */
    public function getModels($makeId) {
        $sql = "SELECT * FROM vehicle_models WHERE make_id = ? ORDER BY model_name ASC";
        return $this->db->fetchAll($sql, [$makeId]);
    }
    
    /**
     * Get trims for a specific model
     */
    public function getTrims($modelId) {
        $sql = "SELECT * FROM vehicle_trims WHERE model_id = ? ORDER BY trim_name ASC";
        return $this->db->fetchAll($sql, [$modelId]);
    }
    
    /**
     * Get years available for a make
     */
    public function getYearsForMake($makeId) {
        $sql = "SELECT DISTINCT SUBSTRING_INDEX(years, '-', 1) as start_year 
                FROM vehicle_models 
                WHERE make_id = ? 
                ORDER BY start_year DESC";
        return $this->db->fetchAll($sql, [$makeId]);
    }
    
    /**
     * Decode VIN and return vehicle information
     */
    public function decodeVIN($vin) {
        $vin = strtoupper(preg_replace('/[^A-Z0-9]/', '', $vin));
        
        if (strlen($vin) < 17) {
            return ['error' => 'Invalid VIN length'];
        }
        
        // Extract WMI (World Manufacturer Identifier)
        $wmi = substr($vin, 0, 3);
        
        // Extract vehicle descriptor section
        $vds = substr($vin, 3, 6);
        
        // Extract vehicle identifier section
        $vis = substr($vin, 9, 8);
        
        // Get year from VIN (10th character)
        $yearCode = $vin[9];
        $year = $this->vinYearToNumber($yearCode);
        
        // Try to match in our database
        $make = $this->identifyMakeFromWMI($wmi);
        
        $result = [
            'vin' => $vin,
            'wmi' => $wmi,
            'year' => $year,
            'make' => $make,
            'country' => $this->getCountryFromWMI($wmi),
            'manufacturer' => $this->getManufacturerFromWMI($wmi)
        ];
        
        return $result;
    }
    
    /**
     * Get compatible parts for a vehicle
     */
    public function getCompatibleParts($trimId = null, $modelId = null, $makeId = null, $year = null) {
        $params = [];
        $whereClauses = [];
        
        if ($trimId) {
            $whereClauses[] = "pvc.trim_id = ?";
            $params[] = $trimId;
        } elseif ($modelId) {
            $whereClauses[] = "pvc.model_id = ?";
            $params[] = $modelId;
        } elseif ($makeId) {
            $whereClauses[] = "pvc.make_id = ?";
            $params[] = $makeId;
        }
        
        if ($year) {
            $whereClauses[] = "? BETWEEN pvc.min_year AND pvc.max_year";
            $params[] = $year;
        }
        
        $whereSql = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
        
        $sql = "SELECT DISTINCT 
                    p.*,
                    c.category_name,
                    s.supplier_name,
                    pvc.confidence_level,
                    pvc.notes as fitment_notes
                FROM part_vehicle_compatibility pvc
                JOIN parts p ON pvc.part_id = p.id
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN suppliers s ON p.supplier_id = s.id
                $whereSql
                AND p.status = 'available'
                ORDER BY p.part_name ASC";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Get vehicles compatible with a part
     */
    public function getCompatibleVehicles($partId) {
        $sql = "SELECT 
                    pvc.*,
                    vm.make_name,
                    vmo.model_name,
                    vt.trim_name,
                    CONCAT(vmo.years, ' ', vm.make_name, ' ', vmo.model_name, 
                           IF(vt.trim_name IS NOT NULL, CONCAT(' ', vt.trim_name), '')) as vehicle_display
                FROM part_vehicle_compatibility pvc
                LEFT JOIN vehicle_makes vm ON pvc.make_id = vm.id
                LEFT JOIN vehicle_models vmo ON pvc.model_id = vmo.id
                LEFT JOIN vehicle_trims vt ON pvc.trim_id = vt.id
                WHERE pvc.part_id = ?
                ORDER BY vm.make_name, vmo.model_name, vt.trim_name";
        
        return $this->db->fetchAll($sql, [$partId]);
    }
    
    /**
     * Add compatibility record
     */
    public function addCompatibility($partId, $trimId = null, $modelId = null, $makeId = null, 
                                     $minYear = null, $maxYear = null, $notes = '', $confidence = 'confirmed') {
        $sql = "INSERT INTO part_vehicle_compatibility 
                (part_id, trim_id, model_id, make_id, min_year, max_year, notes, confidence_level)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        return $this->db->query($sql, [$partId, $trimId, $modelId, $makeId, 
                                       $minYear, $maxYear, $notes, $confidence]);
    }
    
    /**
     * VIN year code to number conversion
     */
    private function vinYearToNumber($code) {
        $yearMap = [
            'A' => 1980, 'B' => 1981, 'C' => 1982, 'D' => 1983, 'E' => 1984,
            'F' => 1985, 'G' => 1986, 'H' => 1987, 'J' => 1988, 'K' => 1989,
            'L' => 1990, 'M' => 1991, 'N' => 1992, 'P' => 1993, 'R' => 1994,
            'S' => 1995, 'T' => 1996, 'V' => 1997, 'W' => 1998, 'X' => 1999,
            'Y' => 2000, '1' => 2001, '2' => 2002, '3' => 2003, '4' => 2004,
            '5' => 2005, '6' => 2006, '7' => 2007, '8' => 2008, '9' => 2009,
            'A' => 2010, 'B' => 2011, 'C' => 2012, 'D' => 2013, 'E' => 2014,
            'F' => 2015, 'G' => 2016, 'H' => 2017, 'J' => 2018, 'K' => 2019,
            'L' => 2020, 'M' => 2021, 'N' => 2022, 'P' => 2023, 'R' => 2024,
            'S' => 2025, 'T' => 2026, 'V' => 2027, 'W' => 2028, 'X' => 2029
        ];
        
        return $yearMap[$code] ?? null;
    }
    
    /**
     * Identify make from WMI code
     */
    private function identifyMakeFromWMI($wmi) {
        $wmiMap = [
            '1G' => 'Chevrolet', '1F' => 'Ford', '1H' => 'Honda', '1J' => 'Jeep',
            '1N' => 'Nissan', '1T' => 'Toyota', '1V' => 'Volkswagen', '1X' => 'Tesla',
            '2C' => 'Chrysler', '2G' => 'General Motors', '2H' => 'Honda',
            '3FA' => 'Ford', '3FC' => 'Chrysler', '4F' => 'Mazda', '4T' => 'Toyota',
            '5N' => 'Nissan', '5T' => 'Toyota', '5Y' => 'Hyundai',
            'JH' => 'Honda', 'JM' => 'Mitsubishi', 'JT' => 'Toyota', 'JN' => 'Nissan',
            'KL' => 'Kia', 'KM' => 'Hyundai', 'KN' => 'Kia', 'KR' => 'Kia',
            'LS' => 'Lexus', 'LV' => 'Volvo', 'MA' => 'Mazda', 'MB' => 'Mercedes-Benz',
            'ME' => 'Mitsubishi', 'MF' => 'Mitsubishi', 'MH' => 'Mitsubishi',
            'MJ' => 'Jeep', 'MM' => 'Mitsubishi', 'MN' => 'Mitsubishi',
            'MR' => 'Mitsubishi', 'MS' => 'Mitsubishi', 'MT' => 'Mitsubishi',
            'MU' => 'Mitsubishi', 'MW' => 'Mitsubishi', 'NM' => 'Mitsubishi',
            'SA' => 'Subaru', 'SC' => 'Subaru', 'SE' => 'Subaru', 'SJ' => 'Subaru',
            'SL' => 'Subaru', 'SM' => 'Subaru', 'SN' => 'Subaru', 'SR' => 'Subaru',
            'SS' => 'Subaru', 'ST' => 'Subaru', 'SU' => 'Subaru', 'SV' => 'Subaru',
            'SX' => 'Subaru', 'SZ' => 'Subaru', 'TM' => 'Toyota', 'TR' => 'Toyota',
            'TS' => 'Toyota', 'TV' => 'Toyota', 'VF' => 'Ford', 'VG' => 'Nissan',
            'VW' => 'Volkswagen', 'VY' => 'Volkswagen', 'WA' => 'Audi',
            'WB' => 'BMW', 'WC' => 'DaimlerChrysler', 'WD' => 'Mercedes-Benz',
            'WE' => 'Mercedes-Benz', 'WF' => 'Mercedes-Benz', 'WG' => 'Mercedes-Benz',
            'WH' => 'Mercedes-Benz', 'WJ' => 'Jeep', 'WL' => 'Mercedes-Benz',
            'WM' => 'Mercedes-Benz', 'WN' => 'BMW', 'WP' => 'Porsche',
            'WR' => 'Mercedes-Benz', 'WS' => 'Suzuki', 'WT' => 'Mercedes-Benz',
            'WU' => 'Mercedes-Benz', 'WV' => 'Volkswagen', 'WW' => 'Mercedes-Benz',
            'WX' => 'Mercedes-Benz', 'WY' => 'Mercedes-Benz', 'WZ' => 'Mercedes-Benz',
            'XA' => 'Mazda', 'XE' => 'Mazda', 'XG' => 'Mazda', 'XH' => 'Mazda',
            'XJ' => 'Mazda', 'XK' => 'Mazda', 'XL' => 'Mazda', 'XM' => 'Mazda',
            'XN' => 'Mazda', 'XP' => 'Mazda', 'XS' => 'Mazda', 'XT' => 'Mazda',
            'XV' => 'Mazda', 'XW' => 'Mazda', 'XX' => 'Mazda', 'XY' => 'Mazda',
            'XZ' => 'Mazda', 'YK' => 'Suzuki', 'YM' => 'Suzuki', 'YN' => 'Suzuki',
            'YS' => 'Suzuki', 'YT' => 'Suzuki', 'YV' => 'Volkswagen',
            'YV1' => 'Volvo', 'YV2' => 'Volvo', 'YV3' => 'Volvo',
            'ZAR' => 'Alfa Romeo', 'ZAV' => 'AvtoVAZ', 'ZAZ' => 'ZAZ',
            'ZBA' => 'Citroën', 'ZBR' => 'Bugatti', 'ZCG' => 'Cagiva',
            'ZCF' => 'Fiat', 'ZCP' => 'Fiat', 'ZCS' => 'Fiat',
            'ZCW' => 'Fiat', 'ZCZ' => 'Fiat', 'ZDA' => 'Fiat',
            'ZDF' => 'Fiat', 'ZDM' => 'Fiat', 'ZDN' => 'Fiat',
            'ZDW' => 'Fiat', 'ZDX' => 'Fiat', 'ZFA' => 'Fiat',
            'ZFC' => 'Fiat', 'ZFF' => 'Fiat', 'ZGA' => 'Fiat',
            'ZGB' => 'Fiat', 'ZGU' => 'Fiat', 'ZGW' => 'Fiat',
            'ZHC' => 'Fiat', 'ZHV' => 'Fiat', 'ZLA' => 'Fiat',
            'ZLC' => 'Fiat', 'ZLE' => 'Fiat', 'ZLH' => 'Fiat',
            'ZLJ' => 'Fiat', 'ZLM' => 'Fiat', 'ZLN' => 'Fiat',
            'ZLP' => 'Fiat', 'ZLS' => 'Fiat', 'ZLT' => 'Fiat',
            'ZLV' => 'Fiat', 'ZLX' => 'Fiat', 'ZLY' => 'Fiat',
            'ZLZ' => 'Fiat', 'ZMA' => 'Maserati', 'ZMB' => 'Maybach',
            'ZMC' => 'Maserati', 'ZMD' => 'Microcar', 'ZME' => 'Maserati',
            'ZMF' => 'Maserati', 'ZMG' => 'Magna Steyr', 'ZMI' => 'Microcar',
            'ZMM' => 'Microcar', 'ZMN' => 'Microcar', 'ZMP' => 'Microcar',
            'ZMR' => 'Microcar', 'ZMS' => 'Maserati', 'ZMT' => 'Maserati',
            'ZMX' => 'Maserati', 'ZMY' => 'Maserati', 'ZMZ' => 'Maserati',
            'ZNA' => 'Citroën', 'ZNB' => 'Citroën', 'ZNC' => 'Citroën',
            'ZND' => 'Citroën', 'ZNE' => 'Citroën', 'ZNF' => 'Citroën',
            'ZNG' => 'Citroën', 'ZNH' => 'Citroën', 'ZNI' => 'Citroën',
            'ZNJ' => 'Citroën', 'ZNK' => 'Citroën', 'ZNL' => 'Citroën',
            'ZNM' => 'Citroën', 'ZNN' => 'Citroën', 'ZNT' => 'Citroën',
            'ZNU' => 'Citroën', 'ZNV' => 'Citroën', 'ZNW' => 'Citroën',
            'ZNX' => 'Citroën', 'ZNY' => 'Citroën', 'ZNZ' => 'Citroën',
            'ZPA' => 'Peugeot', 'ZPB' => 'Peugeot', 'ZPC' => 'Peugeot',
            'ZPD' => 'Peugeot', 'ZPE' => 'Peugeot', 'ZPF' => 'Peugeot',
            'ZPG' => 'Peugeot', 'ZPH' => 'Peugeot', 'ZPJ' => 'Peugeot',
            'ZPK' => 'Peugeot', 'ZPL' => 'Peugeot', 'ZPM' => 'Peugeot',
            'ZPN' => 'Peugeot', 'ZPP' => 'Peugeot', 'ZPR' => 'Peugeot',
            'ZPS' => 'Peugeot', 'ZPT' => 'Peugeot', 'ZPU' => 'Peugeot',
            'ZPV' => 'Peugeot', 'ZPW' => 'Peugeot', 'ZPX' => 'Peugeot',
            'ZPY' => 'Peugeot', 'ZPZ' => 'Peugeot', 'ZRA' => 'Renault',
            'ZRB' => 'Renault', 'ZRC' => 'Renault', 'ZRD' => 'Renault',
            'ZRE' => 'Renault', 'ZRF' => 'Renault', 'ZRG' => 'Renault',
            'ZRH' => 'Renault', 'ZRI' => 'Renault', 'ZRJ' => 'Renault',
            'ZRK' => 'Renault', 'ZRL' => 'Renault', 'ZRM' => 'Renault',
            'ZRN' => 'Renault', 'ZRP' => 'Renault', 'ZRR' => 'Renault',
            'ZRS' => 'Renault', 'ZRT' => 'Renault', 'ZRU' => 'Renault',
            'ZRV' => 'Renault', 'ZRW' => 'Renault', 'ZRX' => 'Renault',
            'ZRY' => 'Renault', 'ZRZ' => 'Renault', 'ZSA' => 'Citroën',
            'ZSB' => 'Citroën', 'ZSC' => 'Citroën', 'ZSE' => 'Citroën',
            'ZSF' => 'Citroën', 'ZSG' => 'Citroën', 'ZSH' => 'Citroën',
            'ZSJ' => 'Citroën', 'ZSK' => 'Citroën', 'ZSL' => 'Citroën',
            'ZSM' => 'Citroën', 'ZSN' => 'Citroën', 'ZSO' => 'Citroën',
            'ZSP' => 'Citroën', 'ZSR' => 'Citroën', 'ZSS' => 'Citroën',
            'ZST' => 'Citroën', 'ZSU' => 'Citroën', 'ZSV' => 'Citroën',
            'ZSW' => 'Citroën', 'ZSX' => 'Citroën', 'ZSY' => 'Citroën',
            'ZSZ' => 'Citroën', 'ZTA' => 'Toyota', 'ZTB' => 'Toyota',
            'ZTC' => 'Toyota', 'ZTD' => 'Toyota', 'ZTE' => 'Toyota',
            'ZTF' => 'Toyota', 'ZTG' => 'Toyota', 'ZTH' => 'Toyota',
            'ZTJ' => 'Toyota', 'ZTK' => 'Toyota', 'ZTL' => 'Toyota',
            'ZTM' => 'Toyota', 'ZTN' => 'Toyota', 'ZTP' => 'Toyota',
            'ZTR' => 'Toyota', 'ZTS' => 'Toyota', 'ZTT' => 'Toyota',
            'ZTU' => 'Toyota', 'ZTV' => 'Toyota', 'ZTW' => 'Toyota',
            'ZTX' => 'Toyota', 'ZTY' => 'Toyota', 'ZUA' => 'Mazda',
            'ZUB' => 'Mazda', 'ZUC' => 'Mazda', 'ZUD' => 'Mazda',
            'ZUE' => 'Mazda', 'ZUF' => 'Mazda', 'ZUG' => 'Mazda',
            'ZUH' => 'Mazda', 'ZUJ' => 'Mazda', 'ZUK' => 'Mazda',
            'ZUL' => 'Mazda', 'ZUM' => 'Mazda', 'ZUN' => 'Mazda',
            'ZUP' => 'Mazda', 'ZUQ' => 'Mazda', 'ZUR' => 'Mazda',
            'ZUS' => 'Mazda', 'ZUT' => 'Mazda', 'ZUU' => 'Mazda',
            'ZUV' => 'Mazda', 'ZUW' => 'Mazda', 'ZUX' => 'Mazda',
            'ZUY' => 'Mazda', 'ZUZ' => 'Mazda', 'ZVA' => 'Citroën',
            'ZVB' => 'Citroën', 'ZVC' => 'Citroën', 'ZVD' => 'Citroën',
            'ZVE' => 'Citroën', 'ZVF' => 'Citroën', 'ZVG' => 'Citroën',
            'ZVH' => 'Citroën', 'ZVI' => 'Citroën', 'ZVJ' => 'Citroën',
            'ZVK' => 'Citroën', 'ZVL' => 'Citroën', 'ZVM' => 'Citroën',
            'ZVN' => 'Citroën', 'ZVO' => 'Citroën', 'ZVP' => 'Citroën',
            'ZVQ' => 'Citroën', 'ZVR' => 'Citroën', 'ZVS' => 'Citroën',
            'ZVT' => 'Citroën', 'ZVU' => 'Citroën', 'ZVV' => 'Citroën',
            'ZVW' => 'Citroën', 'ZVX' => 'Citroën', 'ZVY' => 'Citroën',
            'ZVZ' => 'Citroën', 'ZWA' => 'Audi', 'ZWB' => 'Audi',
            'ZWC' => 'Audi', 'ZWD' => 'Audi', 'ZWE' => 'Audi',
            'ZWF' => 'Audi', 'ZWG' => 'Audi', 'ZWH' => 'Audi',
            'ZWJ' => 'Audi', 'ZWL' => 'Audi', 'ZWM' => 'Audi',
            'ZWN' => 'Audi', 'ZWP' => 'Audi', 'ZWR' => 'Audi',
            'ZWS' => 'Audi', 'ZWT' => 'Audi', 'ZWU' => 'Audi',
            'ZWV' => 'Audi', 'ZWW' => 'Audi', 'ZWX' => 'Audi',
            'ZWY' => 'Audi', 'ZWZ' => 'Audi', 'ZX1' => 'Mitsubishi',
            'ZX2' => 'Mitsubishi', 'ZX3' => 'Mitsubishi', 'ZX4' => 'Mitsubishi',
            'ZX5' => 'Mitsubishi', 'ZX6' => 'Mitsubishi', 'ZX7' => 'Mitsubishi',
            'ZX8' => 'Mitsubishi', 'ZX9' => 'Mitsubishi', 'ZXA' => 'Mitsubishi',
            'ZXB' => 'Mitsubishi', 'ZXC' => 'Mitsubishi', 'ZXD' => 'Mitsubishi',
            'ZXE' => 'Mitsubishi', 'ZXF' => 'Mitsubishi', 'ZXG' => 'Mitsubishi',
            'ZXH' => 'Mitsubishi', 'ZXI' => 'Mitsubishi', 'ZXJ' => 'Mitsubishi',
            'ZXK' => 'Mitsubishi', 'ZXL' => 'Mitsubishi', 'ZXM' => 'Mitsubishi',
            'ZXN' => 'Mitsubishi', 'ZXP' => 'Mitsubishi', 'ZXQ' => 'Mitsubishi',
            'ZXR' => 'Mitsubishi', 'ZXS' => 'Mitsubishi', 'ZXT' => 'Mitsubishi',
            'ZXU' => 'Mitsubishi', 'ZXV' => 'Mitsubishi', 'ZXW' => 'Mitsubishi',
            'ZXX' => 'Mitsubishi', 'ZXY' => 'Mitsubishi', 'ZXZ' => 'Mitsubishi',
            'ZY1' => 'Mitsubishi', 'ZY2' => 'Mitsubishi', 'ZY3' => 'Mitsubishi',
            'ZY4' => 'Mitsubishi', 'ZY5' => 'Mitsubishi', 'ZY6' => 'Mitsubishi',
            'ZY7' => 'Mitsubishi', 'ZY8' => 'Mitsubishi', 'ZY9' => 'Mitsubishi',
            'ZYA' => 'Mitsubishi', 'ZYB' => 'Mitsubishi', 'ZYC' => 'Mitsubishi',
            'ZYD' => 'Mitsubishi', 'ZYE' => 'Mitsubishi', 'ZYF' => 'Mitsubishi',
            'ZYG' => 'Mitsubishi', 'ZYH' => 'Mitsubishi', 'ZYJ' => 'Mitsubishi',
            'ZYK' => 'Mitsubishi', 'ZYL' => 'Mitsubishi', 'ZYM' => 'Mitsubishi',
            'ZYN' => 'Mitsubishi', 'ZYP' => 'Mitsubishi', 'ZYQ' => 'Mitsubishi',
            'ZYR' => 'Mitsubishi', 'ZYS' => 'Mitsubishi', 'ZYT' => 'Mitsubishi',
            'ZYU' => 'Mitsubishi', 'ZYV' => 'Mitsubishi', 'ZYW' => 'Mitsubishi',
            'ZYX' => 'Mitsubishi', 'ZYY' => 'Mitsubishi', 'ZYZ' => 'Mitsubishi',
            'ZZZ' => 'Unknown'
        ];
        
        return $wmiMap[$wmi] ?? 'Unknown';
    }
    
    /**
     * Get country from WMI code
     */
    private function getCountryFromWMI($wmi) {
        $firstChar = $wmi[0];
        
        $countryMap = [
            '1' => 'United States',
            '2' => 'Canada',
            '3' => 'Mexico',
            '4' => 'United States',
            '5' => 'United States',
            '9' => 'Brazil',
            'J' => 'Japan',
            'K' => 'South Korea',
            'L' => 'China',
            'M' => 'United Kingdom',
            'N' => 'Netherlands',
            'R' => 'Taiwan',
            'S' => 'United Kingdom',
            'T' => 'Switzerland',
            'V' => 'France',
            'W' => 'Germany',
            'X' => 'Russia',
            'Y' => 'Sweden',
            'Z' => 'Italy'
        ];
        
        return $countryMap[$firstChar] ?? 'Unknown';
    }
    
    /**
     * Get manufacturer from WMI
     */
    private function getManufacturerFromWMI($wmi) {
        return $this->identifyMakeFromWMI($wmi);
    }
}

// API endpoint handler
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/api/config.php';
    
    $vc = new VehicleCompatibility();
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($method) {
        case 'GET':
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'makes':
                    apiSuccess($vc->getMakes(), 'Makes retrieved');
                    break;
                    
                case 'models':
                    $makeId = $_GET['make_id'] ?? null;
                    if (!$makeId) apiError('Make ID required');
                    apiSuccess($vc->getModels($makeId), 'Models retrieved');
                    break;
                    
                case 'trims':
                    $modelId = $_GET['model_id'] ?? null;
                    if (!$modelId) apiError('Model ID required');
                    apiSuccess($vc->getTrims($modelId), 'Trims retrieved');
                    break;
                    
                case 'decode-vin':
                    $vin = $_GET['vin'] ?? '';
                    if (!$vin) apiError('VIN required');
                    $result = $vc->decodeVIN($vin);
                    if (isset($result['error'])) {
                        apiError($result['error']);
                    }
                    apiSuccess($result, 'VIN decoded');
                    break;
                    
                case 'compatible-parts':
                    $trimId = $_GET['trim_id'] ?? null;
                    $modelId = $_GET['model_id'] ?? null;
                    $makeId = $_GET['make_id'] ?? null;
                    $year = $_GET['year'] ?? null;
                    
                    $parts = $vc->getCompatibleParts($trimId, $modelId, $makeId, $year);
                    apiSuccess(['parts' => $parts], 'Compatible parts retrieved');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        case 'POST':
            $input = getJsonInput();
            $action = $_GET['action'] ?? '';
            
            switch ($action) {
                case 'add-compatibility':
                    $partId = $input['part_id'] ?? null;
                    $trimId = $input['trim_id'] ?? null;
                    $modelId = $input['model_id'] ?? null;
                    $makeId = $input['make_id'] ?? null;
                    $minYear = $input['min_year'] ?? null;
                    $maxYear = $input['max_year'] ?? null;
                    $notes = $input['notes'] ?? '';
                    $confidence = $input['confidence_level'] ?? 'confirmed';
                    
                    if (!$partId) apiError('Part ID required');
                    
                    $vc->addCompatibility($partId, $trimId, $modelId, $makeId, 
                                         $minYear, $maxYear, $notes, $confidence);
                    apiSuccess(null, 'Compatibility added');
                    break;
                    
                default:
                    apiError('Invalid action', 400);
            }
            break;
            
        default:
            apiError('Method not allowed', 405);
    }
}
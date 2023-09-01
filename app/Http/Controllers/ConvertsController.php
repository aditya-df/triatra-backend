<?php

namespace App\Http\Controllers;

use Laravel\Lumen\Routing\Controller as BaseController;

class ConvertsController extends BaseController
{
    public function conversion($parameter)
    {
        $output = array();
        $index_array = array_keys($parameter);

        for ($i=0; $i < count($index_array); $i++) {
            $value_array = strtoupper($parameter[$index_array[$i]]);

            switch (strtoupper($index_array[$i])) {
                case 'UOM':
                    $new_value = "";
                    switch ($value_array) {
                        case 'PC':
                            $new_value = "ST";
                            break;
                        case 'EU':
                            $new_value = "EE";
                            break;
                        case 'PAC':
                            $new_value = "PAK";
                            break;
                        default:
                            $new_value = $value_array;
                            break;
                    }
                    break;
                case 'PARTNER':
                    $new_value = "";
                    switch ($value_array) {
                        case 'SH':
                            $new_value = "WE";
                            break;
                        case 'SP':
                            $new_value = "AG";
                            break;
                        default:
                            $new_value = $value_array;
                            break;
                    }
                    break;
                
                default:
                    $new_value = "Not yet set parameter fuction for Convert";
                    break;
            }

            $output[$index_array[$i]] = $new_value;
        }

        return $output;
    }
}

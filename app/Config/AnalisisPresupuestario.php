<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class AnalisisPresupuestario extends BaseConfig
{
    public int $mesesHistoricos = 3;
    public float $usoAlertaPorcentaje = 80.0;
    public float $variacionAlertaPorcentaje = 20.0;
}

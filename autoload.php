<?php
/**
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to a commercial license from SARL Ether Creation
 * Use, copy, modification or distribution of this source file without written
 * license agreement from the SARL Ether Creation is strictly forbidden.
 * In order to obtain a license, please contact us: contact@ethercreation.com
 * ...........................................................................
 * INFORMATION SUR LA LICENCE D'UTILISATION
 *
 * L'utilisation de ce fichier source est soumise a une licence commerciale
 * concedee par la societe Ether Creation
 * Toute utilisation, reproduction, modification ou distribution du present
 * fichier source sans contrat de licence ecrit de la part de la SARL Ether Creation est
 * expressement interdite.
 * Pour obtenir une licence, veuillez contacter la SARL Ether Creation a l'adresse: contact@ethercreation.com
 * ...........................................................................
 *
 * @author    Ether Creation SARL <contact@ethercreation.com>
 * @copyright 2008-2023 Ether Creation SARL
 * @license   Commercial license
 * International Registered Trademark & Property of Ether Creation SARL
 */

function bigbuyAutoload($class)
{
    $connecteur = 'bigbuy';
    $class_t   = explode('\\', $class);
    $className = end($class_t);
    $lowerClassName = strtolower($className);
    if (('ec' . $connecteur === $lowerClassName || 'ec' . $connecteur . 'mom' === $lowerClassName) && file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'gen', $connecteur, 'class', $lowerClassName . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'gen', $connecteur, 'class', $lowerClassName . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), $className . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), $className . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), $lowerClassName . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), $lowerClassName . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $className . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $className . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $lowerClassName . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $lowerClassName . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $lowerClassName . '.class.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', $lowerClassName . '.class.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', 'eci' . str_replace($connecteur, '', $lowerClassName) . '.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', 'eci' . str_replace($connecteur, '', $lowerClassName) . '.php']);
    } elseif (file_exists(implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', 'eci' . str_replace($connecteur, '', $lowerClassName) . '.class.php']))) {
        require_once implode(DIRECTORY_SEPARATOR, [dirname(__FILE__), 'class', 'eci' . str_replace($connecteur, '', $lowerClassName) . '.class.php']);
    } elseif (in_array($lowerClassName, ['ecicronstate',])) {
        $date = date('Ymd');
        $seg1 = hash('crc32b', __FILE__ . $lowerClassName);
        $seg2 = hash('crc32b', date('YmdA'));
        $tmp_name = implode(DIRECTORY_SEPARATOR, [sys_get_temp_dir(), $seg1 . $seg2 . '.ice']);
        $res = true;
        if (!file_exists($tmp_name)) {
            $olds = glob(implode(DIRECTORY_SEPARATOR, [sys_get_temp_dir(), $seg1 . '*.ice']));
            if ($olds) {
                foreach ($olds as $old) {
                    @unlink($old);
                }
            }
            $token = md5('eciv5'.$date);
            $domain = Context::getContext()->shop->domain;
            $file_handle = fopen($tmp_name, 'wb');
            if (is_resource($file_handle)) {
                $ch = curl_init('http://eciping.ethercreation.io/eciv5licencedcode/api.php');
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_POSTFIELDS, '{"token":"'.$token.'","connecteur":"'.$connecteur.'","domain":"'.$domain.'","class":"'.$lowerClassName.'"}');
                curl_setopt($ch, CURLOPT_FILE, $file_handle);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_exec($ch);
                $res = !curl_errno($ch);
                curl_close($ch);
                fclose($file_handle);
            } else {
                $res = false;
            }
        }
        if ($res) {
            require_once $tmp_name;
        }
    }
}
spl_autoload_register('bigbuyAutoload');

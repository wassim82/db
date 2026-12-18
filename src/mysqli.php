<?php
namespace madtec\db;
class Mysqli
{
	private $wasmysqli;
	
	private $reqs = array();
	
	public function __construct($host,$user,$pass,$bdd)
    {
		mb_internal_encoding("UTF-8");
		// connexion directe sur la base + jeu de caractères côté client (fiabilise esc()) - 12/2026
		$this->wasmysqli = mysqli_connect($host,$user,$pass,$bdd);
		if (!$this->wasmysqli) {
			printf("Echec de la connexion : %s\n", mysqli_connect_error());
			exit();
		}
		mysqli_set_charset($this->wasmysqli, 'utf8');
    }
	
		
	function res($sql)
	{

		$result = mysqli_query($this->wasmysqli,$sql);
		if (!($result instanceof \mysqli_result)) { return null; }
		$rs = mysqli_fetch_array( $result );
		return $rs[0] ?? null;
	}

	function req($sql)
	{

		$result = mysqli_query($this->wasmysqli,$sql);
		return($result);
	}

	// PHP 8.1+ : une requête en erreur lève une exception ; on la journalise et on continue (comportement PHP 7) - 12/2026
	function req_mass($sqls)
	{
		$erreurs = 0;
		for($i = 0; $i < sizeof($sqls); $i++)
		{
			try {
				if (mysqli_query($this->wasmysqli,$sqls[$i]) === false) { $erreurs++; }
			} catch (\mysqli_sql_exception $e) {
				$erreurs++;
				error_log('req_mass : '.$e->getMessage().' - '.mb_substr($sqls[$i], 0, 300));
			}
		}
		return $erreurs;
	}
	
	function sql_encode($var)
	{
		return $this->esc($var);
	}

	function esc($var)
	{

		$var = trim((string) $var);
		$var = mysqli_real_escape_string($this->wasmysqli,$var);
		return $var;
	}
	
	

	function sta($sql)
	{
		$result = mysqli_query($this->wasmysqli,$sql);
		if (!($result instanceof \mysqli_result)) { return array(); }
		$fields = mysqli_fetch_fields($result);
		$res = array();
		$i = 0;
		while($rs = mysqli_fetch_array($result))
		{
			$champs = array();
			foreach ($fields as $val)
			{
				$champs[$val->name] = $rs[$val->name];
			}
			$res[$i] = $champs;
			$i++;
		}
		return $res;
	}


	function sql_insert($champs,$table, $mode = "")
	{

		$sql = "INSERT INTO ".$table." ";
		$sqlchamps = "";
		$sqlvaleurs = "";

		reset($champs);
		for ($i = 0; $i < sizeof($champs); $i++)
		{
			$sqla = "";
			if($i<sizeof($champs)&&$i>0)
			{
				$sqla = ", ";
			}
			$sqlchamps .= $sqla."`".$champs[$i][0]."`";
			$sqlvaleurs .= $sqla."'".$this->sql_encode($champs[$i][1])."'";
			$sqla = "";
		}
		$sql .= "(".$sqlchamps.") VALUES (".$sqlvaleurs.")";
		
		if($mode=="")
		{
			mysqli_query($this->wasmysqli,$sql);
			return mysqli_insert_id($this->wasmysqli);
		}
		else if($mode=="multins")
		{
			return ", (".$sqlvaleurs.")";
		}
		else
		{
			return $sql;
		}
	}
	
	function sql_replace($champs,$table, $mode = "")
	{

		$sql = "REPLACE INTO ".$table." ";
		$sqlchamps = "";
		$sqlvaleurs = "";

		reset($champs);
		for ($i = 0; $i < sizeof($champs); $i++)
		{
			$sqla = "";
			if($i<sizeof($champs)&&$i>0)
			{
				$sqla = ", ";
			}
			$sqlchamps .= $sqla."`".$champs[$i][0]."`";
			$sqlvaleurs .= $sqla."'".$this->sql_encode($champs[$i][1])."'";
			$sqla = "";
		}
		$sql .= "(".$sqlchamps.") VALUES (".$sqlvaleurs.")";
		
		if($mode=="")
		{
			mysqli_query($this->wasmysqli,$sql);
			return mysqli_insert_id($this->wasmysqli);
		}
		else if($mode=="multins")
		{
			return ", (".$sqlvaleurs.")";
		}
		else
		{
			return $sql;
		}
	}
	
	function inserts($ch,$val,$tbl)
	{
		if (empty($ch) || empty($val)) { return; }
		$sql = "INSERT INTO ".$this->chformat($tbl)." ";
		
		$sql .= " (";
		for($i=0;$i<sizeof($ch);$i++)
		{
			$sql .= " ".$this->chformat($ch[$i]);
			
			if($i<sizeof($ch)-1)
			{
				$sql .= ",";
			}
		}
		$sql .= " ) VALUES ";
		
		for($i=0;$i<sizeof($val);$i++)
		{
			$sql .= "(";
			for($i2=0;$i2<sizeof($val[$i]);$i2++)
			{
				$sql .= "'".$this->esc($val[$i][$i2])."'";
				if($i2<sizeof($val[$i])-1)
				{
					$sql .= ",";
				}
			}
			$sql .= ")";
			if($i<sizeof($val)-1)
			{
				$sql .= ",";
			}
		}

		
		$this->req($sql);
	}
	
	function sql_multins($champs,$table,$cpt)
	{
		if($cpt==1)
		{
			return $this->sql_insert($champs,$table, "r");
		}
		else
		{
			return $this->sql_insert($champs,$table, "multins");
		}
		
	}
	

	function sql_concat($champs,$mot)
	{
		$sql_c = "";
		for ($i=0;$i<sizeof($champs);$i++)
		{
			if(substr($champs[$i],0,1)=='`')
			{
				$sql_c .= ", UPPER(".$champs[$i].")";
			}
			else
			{
				$sql_c .= ", UPPER(`".$champs[$i]."`)";
			}
			
		}
		$sql_c = "CONCAT_WS( ' '".$sql_c." )";
		

		$mot = str_replace("+"," ",$mot);
		$mot = str_replace("'","",$mot);
		while (strpos($mot,"  ")>0)
		{
			$mot = str_replace("  "," ",$mot);
		}
		$mot = strtoupper(trim($mot));

		$sql = str_replace(" ","%' AND ".$sql_c." LIKE '%",$this->sql_encode($mot)."%'");
		
		$sql = $sql_c." LIKE '%".$sql;

	return $sql;

	}

	function sql_update($champs,$table,$where = " WHERE 1 = 2 ",$mode = "exec")
	{
		if (empty($champs)) { return ($mode=="exec") ? null : ""; }
		$sql = "UPDATE ".$table." SET ";
		reset($champs);
		for ($i = 0; $i <= (sizeof($champs)-1); $i++)
		{
			$sqla = "";
			if($i<(sizeof($champs)-1))
			{
				$sqla = ", ";
			}
			$sql .= "`".$champs[$i][0]."` = '".$this->sql_encode($champs[$i][1])."'".$sqla;
			$sqla = "";
		}
		$sql .= $where;
		
		if($mode=="exec")
			{mysqli_query($this->wasmysqli,$sql);}
		else
			{return $sql;}
	}
	
	function chformat($ch)
	{
		$ch = str_replace(array("`"),"",$ch);
		$ch = "`".trim($ch)."`";
		return $ch;
	}

}

	
	
	
?>

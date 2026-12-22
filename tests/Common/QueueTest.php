<?php

use Cleantalk\Common\Queue;
use PHPUnit\Framework\TestCase;

class QueueTest extends TestCase {

	public function setUp(): void
	{
		update_option('cleantalk_sfw_update_queue', array() );
	}

	public function testIsQueueInProgress() {
		$queue = new \Cleantalk\ApbctWP\Queue();
		$this->assertIsBool($queue->isQueueInProgress());
	}

	public function testIsQueueInProgress_false() {
		$queue = new \Cleantalk\ApbctWP\Queue();
		$queue->queue['stages'] = array();
		$this->assertFalse($queue->isQueueInProgress());
	}

	public function testIsQueueInProgress_true() {
		$queue = new \Cleantalk\ApbctWP\Queue();
		$queue->queue['stages'][] = array(
			'status' => 'NULL'
		);
		$queue->queue['stages'][] = array(
			'status' => 'IN_PROGRESS'
		);
		$queue->queue['stages'][] = array(
			'status' => 'FINISHED'
		);
		$this->assertTrue($queue->isQueueInProgress());
	}

	public function testExecuteStageMovesErrorsOfRetriedStageOnSuccess() {
		$queue = new \Cleantalk\ApbctWP\Queue();
		$queue->queue['stages'] = array(
			$this->prepareStage('apbct_test_queue_stage__success', 1, array(array('CONNECTION_ERROR'))),
		);
		$queue->saveQueue($queue->queue);

		$queue->executeStage();

		$stage = $queue->queue['stages'][0];
		$this->assertSame('FINISHED', $stage['status']);
		$this->assertArrayNotHasKey('error', $stage);
		$this->assertSame(array(array('CONNECTION_ERROR')), $stage['retried_errors']);
	}

	public function testExecuteStageKeepsErrorsWhenTriesExhausted() {
		$queue = new \Cleantalk\ApbctWP\Queue();
		$queue->queue['stages'] = array(
			$this->prepareStage('apbct_test_queue_stage__fail', 2, array(array('CONNECTION_ERROR'))),
		);
		$queue->saveQueue($queue->queue);

		$queue->executeStage();

		$stage = $queue->queue['stages'][0];
		$this->assertSame('FINISHED', $stage['status']);
		$this->assertSame(array(array('CONNECTION_ERROR'), array('STILL_FAILED')), $stage['error']);
		$this->assertArrayNotHasKey('retried_errors', $stage);
	}

	private function prepareStage($name, $tries, $errors) {
		return array(
			'name'           => $name,
			'status'         => 'NULL',
			'tries'          => $tries,
			'accepted_tries' => 3,
			'args'           => array(),
			'pid'            => null,
			'error'          => $errors,
		);
	}

}

function apbct_test_queue_stage__success() {
	return true;
}

function apbct_test_queue_stage__fail() {
	return array('error' => array('STILL_FAILED'));
}
